<?php

namespace App\Domain\Cms;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * Public media library: images, video (mp4/webm), PDF/plans. Stored on the `public` disk under media/YYYY/MM.
 * PRIVATE files (contracts, payment proofs, lead attachments) must NOT go through this class.
 */
final class MediaLibrary
{
    public const DISK = 'public';

    public const VARIANT_WIDTHS = [480, 960, 1600];

    public const COLLECTIONS = [
        'hero' => 'Imagine principală',
        'exterior' => 'Exterior',
        'interior' => 'Interior',
        'gallery' => 'Galerie',
        'plan' => 'Planuri',
        'video' => 'Video',
        'document' => 'Documente',
    ];

    /** real MIME (finfo) => [kind, extension] */
    private const TYPES = [
        'image/jpeg' => ['image', 'jpg'],
        'image/png' => ['image', 'png'],
        'image/webp' => ['image', 'webp'],
        'image/gif' => ['image', 'gif'],
        'video/mp4' => ['video', 'mp4'],
        'video/webm' => ['video', 'webm'],
        'application/pdf' => ['pdf', 'pdf'],
    ];

    /** max bytes per kind */
    private const MAX_BYTES = ['image' => 25 * 1024 * 1024, 'video' => 250 * 1024 * 1024, 'pdf' => 40 * 1024 * 1024];

    private const MAX_PIXELS = 60_000_000;

    /** @return list<string> */
    public static function acceptedMimes(?string $kind = null): array
    {
        return array_keys(array_filter(self::TYPES, fn ($t) => $kind === null || $t[0] === $kind));
    }

    public static function maxKilobytes(string $kind): int
    {
        return intdiv((int) config("cms.media.max_bytes.{$kind}", self::MAX_BYTES[$kind]), 1024);
    }

    public static function webpSupported(): bool
    {
        return function_exists('imagewebp') && (bool) (gd_info()['WebP Support'] ?? false);
    }

    /**
     * Validate + store a file. Identical content (sha256) is deduplicated: the existing Media is returned.
     *
     * @param  array<string, mixed>  $attributes  alt, caption, rights_note, source_url, is_authentic, source_key
     *
     * @throws ValidationException
     */
    public function store(SplFileInfo|string $file, array $attributes = [], ?string $originalName = null, string $errorKey = 'file'): Media
    {
        $path = $file instanceof SplFileInfo ? $file->getRealPath() : $file;
        if (! $path || ! is_file($path)) {
            throw ValidationException::withMessages([$errorKey => 'Fișierul nu a putut fi citit.']);
        }
        $originalName ??= ($file instanceof UploadedFile ? $file->getClientOriginalName() : basename($path));
        [$mime, $kind, $ext] = $this->inspect($path, $originalName, $errorKey);

        $sha = hash_file('sha256', $path);
        $existing = Media::where('sha256', $sha)->where('disk', self::DISK)->first();
        if ($existing && Storage::disk(self::DISK)->exists($existing->path)) {
            return $existing;
        }

        $media = new Media(array_intersect_key($attributes, array_flip(['alt', 'caption', 'rights_note', 'source_url', 'is_authentic', 'source_key', 'subtitles'])));
        $media->disk = self::DISK;
        $media->original_name = mb_substr($originalName, 0, 255);
        $this->writeFile($media, $path, $mime, $kind, $ext, $sha, $originalName);
        $media->save();

        return $media;
    }

    /** Replace the file of an existing Media, keeping its id, alt, usages. Old files are removed. */
    public function replace(Media $media, SplFileInfo|string $file, ?string $originalName = null, string $errorKey = 'file'): Media
    {
        $path = $file instanceof SplFileInfo ? $file->getRealPath() : $file;
        if (! $path || ! is_file($path)) {
            throw ValidationException::withMessages([$errorKey => 'Fișierul nu a putut fi citit.']);
        }
        $originalName ??= ($file instanceof UploadedFile ? $file->getClientOriginalName() : basename($path));
        [$mime, $kind, $ext] = $this->inspect($path, $originalName, $errorKey);
        if ($kind !== $this->baseKind($media)) {
            throw ValidationException::withMessages([$errorKey => 'Fișierul nou trebuie să fie de același tip (imagine, video sau PDF) ca fișierul înlocuit.']);
        }
        $old = $this->filePaths($media);
        $sha = hash_file('sha256', $path);
        $media->original_name = mb_substr($originalName, 0, 255);
        $this->writeFile($media, $path, $mime, $kind, $ext, $sha, $originalName);
        $media->save();
        $keep = $this->filePaths($media);
        Storage::disk($media->disk)->delete(array_values(array_diff($old, $keep)));

        return $media;
    }

    /** Delete a media and its files. Refuses when still used, unless $force. */
    public function delete(Media $media, bool $force = false): void
    {
        if (! $force && $this->usages($media) !== []) {
            throw ValidationException::withMessages(['media' => 'Fișierul este folosit în pagini sau modele. Scoate-l întâi de acolo.']);
        }
        $paths = $this->filePaths($media);
        $shared = Media::where('id', '!=', $media->id)->where('path', $media->path)->exists();
        $media->delete();
        if (! $shared) {
            Storage::disk($media->disk)->delete($paths);
        }
    }

    public function setPoster(Media $video, ?Media $poster): void
    {
        if ($poster && $this->baseKind($poster) !== 'image') {
            throw ValidationException::withMessages(['poster' => 'Posterul trebuie să fie o imagine.']);
        }
        $video->poster_media_id = $poster?->id;
        $video->save();
    }

    /** Attach (idempotent per collection) at the end of the collection. */
    public function attach(Model $owner, Media $media, string $collection = 'gallery', ?int $position = null, ?array $meta = null): void
    {
        $q = DB::table('mediables')->where('mediable_type', $owner->getMorphClass())->where('mediable_id', $owner->getKey())->where('collection', $collection);
        if ((clone $q)->where('media_id', $media->id)->exists()) {
            return;
        }
        $position ??= ((int) (clone $q)->max('position')) + 1;
        DB::table('mediables')->insert([
            'media_id' => $media->id, 'mediable_type' => $owner->getMorphClass(), 'mediable_id' => $owner->getKey(),
            'collection' => $collection, 'position' => $position, 'meta' => $meta === null ? null : json_encode($meta),
        ]);
        $owner->unsetRelation('media');
    }

    /**
     * Make a collection contain exactly these media ids, in this order (existing `meta` is preserved).
     *
     * @param  list<int|string>  $mediaIds
     */
    public function syncCollection(Model $owner, string $collection, array $mediaIds): void
    {
        $mediaIds = array_values(array_unique(array_map('intval', array_filter($mediaIds))));
        $valid = Media::whereIn('id', $mediaIds)->pluck('id')->all();
        $mediaIds = array_values(array_filter($mediaIds, fn ($id) => in_array($id, $valid, true)));
        $base = fn () => DB::table('mediables')->where('mediable_type', $owner->getMorphClass())->where('mediable_id', $owner->getKey())->where('collection', $collection);
        $existing = $base()->pluck('id', 'media_id')->all();
        $base()->whereNotIn('media_id', $mediaIds ?: [0])->delete();
        foreach ($mediaIds as $i => $id) {
            if (isset($existing[$id])) {
                DB::table('mediables')->where('id', $existing[$id])->update(['position' => $i + 1]);
            } else {
                DB::table('mediables')->insert([
                    'media_id' => $id, 'mediable_type' => $owner->getMorphClass(), 'mediable_id' => $owner->getKey(),
                    'collection' => $collection, 'position' => $i + 1,
                ]);
            }
        }
        $owner->unsetRelation('media');
    }

    /** @return array<string, list<int>> collection => ordered media ids */
    public function collections(Model $owner): array
    {
        $out = [];
        $rows = DB::table('mediables')->where('mediable_type', $owner->getMorphClass())->where('mediable_id', $owner->getKey())
            ->orderBy('position')->orderBy('id')->get(['media_id', 'collection']);
        foreach ($rows as $r) {
            $out[$r->collection][] = (int) $r->media_id;
        }

        return $out;
    }

    /**
     * Where is this media used? ("unde e folosită")
     *
     * @return list<array{type:string, id:int, label:string, where:string}>
     */
    public function usages(Media $media): array
    {
        $out = [];
        $names = [CatalogItem::class => 'Model', Page::class => 'Pagină', Category::class => 'Categorie'];
        foreach (DB::table('mediables')->where('media_id', $media->id)->get() as $row) {
            $class = Relation::getMorphedModel($row->mediable_type) ?? $row->mediable_type;
            $owner = class_exists($class) ? $class::query()->when(in_array(SoftDeletes::class, class_uses_recursive($class), true), fn ($q) => $q->withTrashed())->find($row->mediable_id) : null;
            $out[] = [
                'type' => $names[$class] ?? class_basename($class), 'id' => (int) $row->mediable_id,
                'label' => $owner ? (string) (method_exists($owner, 't') ? ($owner->t('title') ?? $owner->getKey()) : $owner->getKey()) : '(șters)',
                'where' => self::COLLECTIONS[$row->collection] ?? $row->collection,
            ];
        }
        foreach (Media::where('poster_media_id', $media->id)->get() as $video) {
            $out[] = ['type' => 'Video', 'id' => $video->id, 'label' => (string) $video->original_name, 'where' => 'Poster'];
        }
        foreach ([CatalogItem::class, Page::class, Category::class] as $class) {
            foreach ($class::query()->whereNotNull('blocks')->get(['id', 'title', 'blocks', 'seo']) as $owner) {
                foreach ((array) $owner->blocks as $locale => $blocks) {
                    if (is_array($blocks) && in_array($media->id, BlockRegistry::mediaIds($blocks), true)) {
                        $out[] = ['type' => $names[$class], 'id' => $owner->id, 'label' => (string) $owner->t('title'), 'where' => 'Bloc de conținut ('.strtoupper((string) $locale).')'];
                    }
                }
            }
        }

        return $out;
    }

    /** image|video|pdf from the stored mime (Media.kind may also be "plan"/"document"). */
    public function baseKind(Media $media): string
    {
        return self::TYPES[$media->mime][0] ?? $media->kind;
    }

    /** @return list<string> all stored files (original + variants) */
    public function filePaths(Media $media): array
    {
        return array_values(array_unique(array_filter(array_merge([$media->path], array_values($media->variants ?? [])))));
    }

    /** @return array{0:string,1:string,2:string} mime, kind, extension */
    private function inspect(string $path, string $originalName, string $errorKey): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        if (! isset(self::TYPES[$mime])) {
            throw ValidationException::withMessages([$errorKey => "„{$originalName}”: tip de fișier nepermis ({$mime}). Sunt acceptate imagini JPG/PNG/WebP/GIF, video MP4/WebM și PDF."]);
        }
        [$kind, $ext] = self::TYPES[$mime];
        $max = (int) config("cms.media.max_bytes.{$kind}", self::MAX_BYTES[$kind]);
        if (filesize($path) > $max) {
            throw ValidationException::withMessages([$errorKey => "„{$originalName}” este prea mare (maximum ".round($max / 1048576).' MB).']);
        }
        if ($kind === 'image') {
            $info = @getimagesize($path);
            if (! $info || $info[0] < 1 || $info[1] < 1) {
                throw ValidationException::withMessages([$errorKey => "„{$originalName}” nu este o imagine validă."]);
            }
            if ($info[0] * $info[1] > self::MAX_PIXELS) {
                throw ValidationException::withMessages([$errorKey => "„{$originalName}” are o rezoluție prea mare. Micșoreaz-o sub 60 de megapixeli."]);
            }
        }

        return [$mime, $kind, $ext];
    }

    private function writeFile(Media $media, string $path, string $mime, string $kind, string $ext, string $sha, string $originalName): void
    {
        $disk = Storage::disk(self::DISK);
        $dir = 'media/'.now()->format('Y/m');
        $slug = Str::limit(Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'fisier', 60, '');
        $base = $dir.'/'.substr($sha, 0, 12).'-'.$slug;

        $media->mime = $mime;
        $media->kind = $kind;
        $media->sha256 = $sha;
        $media->width = null;
        $media->height = null;
        $media->variants = null;

        if ($kind !== 'image') {
            $stream = fopen($path, 'rb');
            $disk->put($base.'.'.$ext, $stream, 'public');
            if (is_resource($stream)) {
                fclose($stream);
            }
            $media->path = $base.'.'.$ext;
            $media->size = (int) filesize($path);

            return;
        }

        [$w, $h] = getimagesize($path);
        $orientation = $this->exifOrientation($path, $mime);
        $needsRotate = $orientation > 1;
        $image = null;
        if ($mime !== 'image/gif' && ($needsRotate || $w > min(self::VARIANT_WIDTHS))) {
            @ini_set('memory_limit', '512M');
            $image = $this->load($path, $mime);
            if ($image && $needsRotate) {
                $image = $this->applyOrientation($image, $orientation);
                $w = imagesx($image);
                $h = imagesy($image);
            }
        }

        if ($image && $needsRotate) {
            $disk->put($base.'.'.$ext, $this->encode($image, $ext), 'public'); // upright original
        } else {
            $stream = fopen($path, 'rb');
            $disk->put($base.'.'.$ext, $stream, 'public');
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        $media->path = $base.'.'.$ext;
        $media->size = (int) $disk->size($media->path);
        $media->width = $w;
        $media->height = $h;

        $variants = [];
        if ($image) {
            foreach (self::VARIANT_WIDTHS as $target) {
                if ($w <= $target) {
                    continue; // never upscale
                }
                $th = max(1, (int) round($h * $target / $w));
                $resized = imagecreatetruecolor($target, $th);
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $target, $th, $w, $h);
                $disk->put("{$base}-{$target}.{$ext}", $this->encode($resized, $ext), 'public');
                $variants[(string) $target] = "{$base}-{$target}.{$ext}";
                if (self::webpSupported() && $ext !== 'webp') {
                    $disk->put("{$base}-{$target}.webp", $this->encode($resized, 'webp'), 'public');
                    $variants['webp_'.$target] = "{$base}-{$target}.webp";
                } elseif ($ext === 'webp') {
                    $variants['webp_'.$target] = "{$base}-{$target}.webp";
                }
                imagedestroy($resized);
            }
            imagedestroy($image);
        }
        $media->variants = $variants ?: null;
    }

    private function exifOrientation(string $path, string $mime): int
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return 1;
        }
        $exif = @exif_read_data($path);

        return (int) ($exif['Orientation'] ?? 1);
    }

    private function load(string $path, string $mime): ?\GdImage
    {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if (! $img) {
            return null;
        }
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);

        return $img;
    }

    private function applyOrientation(\GdImage $img, int $orientation): \GdImage
    {
        $rotate = fn (\GdImage $i, int $deg) => imagerotate($i, $deg, 0) ?: $i;
        switch ($orientation) {
            case 2: imageflip($img, IMG_FLIP_HORIZONTAL);
                break;
            case 3: $img = $rotate($img, 180);
                break;
            case 4: imageflip($img, IMG_FLIP_VERTICAL);
                break;
            case 5: $img = $rotate($img, -90);
                imageflip($img, IMG_FLIP_HORIZONTAL);
                break;
            case 6: $img = $rotate($img, -90);
                break;
            case 7: $img = $rotate($img, 90);
                imageflip($img, IMG_FLIP_HORIZONTAL);
                break;
            case 8: $img = $rotate($img, 90);
                break;
        }

        return $img;
    }

    private function encode(\GdImage $img, string $ext): string
    {
        ob_start();
        match ($ext) {
            'jpg' => imagejpeg($img, null, 84),
            'png' => imagepng($img, null, 6),
            'webp' => imagewebp($img, null, 82),
        };

        return (string) ob_get_clean();
    }
}
