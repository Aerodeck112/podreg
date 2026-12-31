<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Support\ImportJournal;
use App\Domain\Import\Support\UrlTool;
use App\Models\Media;
use Illuminate\Support\Facades\Storage;

/**
 * Descarcă originalul (cea mai mare variantă disponibilă), îl deduplică după cheie sursă și sha256,
 * și generează variante responsive (GD) + WebP. Nu substituie niciodată imagini.
 */
class MediaImporter
{
    /** @var array<string,?Media> */
    private array $cache = [];

    public function __construct(private PoliteClient $http, private ImportJournal $journal) {}

    /**
     * @param  array{key?:string,url:string,candidates?:string[],alt?:?string,caption?:?string,title?:?string}  $item
     */
    /** true = nu descarcă nimic; doar regăsește media deja importată. */
    public bool $offline = false;

    public function import(array $item, string $locale = 'ro', ?string $kind = null): ?Media
    {
        $key = $item['key'] ?? $item['media_key'] ?? UrlTool::mediaKey($item['url']);
        if (array_key_exists($key, $this->cache)) {
            if ($this->cache[$key]) {
                $this->applyTexts($this->cache[$key], $item, $locale);
            }

            return $this->cache[$key];
        }
        $media = Media::where('source_key', $key)->first();
        if ($media) {
            $this->applyTexts($media, $item, $locale);
            $this->journal->count('media_reused');

            return $this->cache[$key] = $media;
        }
        // aceeași imagine sub altă cheie (deduplicată după sha256 la o rulare anterioară)
        $known = ImportSource::where(['source_key' => $key, 'type' => 'media', 'state' => 'imported'])->whereNotNull('entity_id')->value('entity_id');
        if ($known && ($media = Media::find($known))) {
            $this->journal->count('media_reused');

            return $this->cache[$key] = $media;
        }
        if ($this->offline) {
            return null; // fără descărcări (--no-media): se leagă doar media deja importată
        }
        $kind ??= UrlTool::mediaKind($item['url']);
        $candidates = array_values(array_unique(array_filter([UrlTool::stripSizeSuffix($item['url']), ...($item['candidates'] ?? []), $item['url']])));
        $src = ImportSource::firstOrNew(['source_key' => $key]);
        if (! $src->exists) {
            $src->fill(['url' => $candidates[0], 'type' => 'media', 'locale' => 'ro', 'state' => 'discovered', 'discovered_via' => ['import']]);
        }
        if (! UrlTool::isInternal($candidates[0])) {
            $src->fill(['state' => 'exception', 'exception_reason' => 'Media găzduită extern — rămâne referință externă, nu se copiază.'])->save();

            return $this->cache[$key] = null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'podmedia');
        $ok = null;
        $last = null;
        foreach ($candidates as $candidate) {
            $last = $this->http->download($candidate, $tmp);
            $this->journal->count('media_requests');
            $isHtml = str_contains($last['type'], 'html');
            if ($last['status'] === 200 && ! $isHtml && is_file($tmp) && filesize($tmp) > 0) {
                $ok = $candidate;
                break;
            }
        }
        $src->fetched_at = now();
        $src->http_status = $last['status'] ?: null;
        $src->content_type = $last['type'] ?: null;
        if (! $ok) {
            @unlink($tmp);
            $src->state = 'error';
            $src->exception_reason = mb_substr('Media lipsă: '.($last['error'] ?? 'HTTP '.$last['status']).' ('.implode(' | ', $candidates).')', 0, 250);
            $src->save();
            $this->journal->warn('media_missing', $key, $src->exception_reason);
            $this->journal->count('media_missing');

            return $this->cache[$key] = null;
        }
        if (filesize($tmp) > (int) config('import.max_media_bytes')) {
            @unlink($tmp);
            $src->fill(['state' => 'exception', 'exception_reason' => 'Fișier peste limita de import — de copiat din exportul uploads al proprietarului.'])->save();

            return $this->cache[$key] = null;
        }
        $sha = hash_file('sha256', $tmp);
        $duplicate = Media::where('sha256', $sha)->first();
        if ($duplicate) {
            @unlink($tmp);
            $src->fill(['state' => 'imported', 'content_hash' => $sha, 'imported_at' => now(), 'entity_type' => $duplicate->getMorphClass(), 'entity_id' => $duplicate->id, 'new_path' => $duplicate->path]);
            $src->mergeMeta(['duplicate_of' => $duplicate->source_key])->save();
            $this->applyTexts($duplicate, $item, $locale);
            $this->journal->count('media_deduplicated');

            return $this->cache[$key] = $duplicate;
        }
        $disk = Storage::disk((string) config('import.media_disk', 'public'));
        $sourcePath = (string) parse_url($ok, PHP_URL_PATH);
        $sub = preg_match('#/uploads/(.+)$#', $sourcePath, $m) ? $m[1] : ltrim($sourcePath, '/');
        $sub = preg_replace('#[^a-zA-Z0-9/_.-]+#', '-', $sub);
        $path = trim((string) config('import.media_dir', 'media/import'), '/').'/'.$sub;
        if ($disk->exists($path) && hash('sha256', (string) $disk->get($path)) !== $sha) {
            $path = preg_replace('/(\.[a-z0-9]+)$/i', '-'.substr($sha, 0, 8).'$1', $path);
        }
        $stream = fopen($tmp, 'r');
        $disk->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        $width = $height = null;
        $mime = $last['type'] ?: null;
        $variants = [];
        if ($kind === 'image' && UrlTool::ext($ok) !== 'svg') {
            $info = @getimagesize($tmp);
            if ($info) {
                [$width, $height] = $info;
                $mime = $info['mime'];
                $variants = $this->variants($tmp, $path, $info);
            }
        }
        @unlink($tmp);
        $media = new Media([
            'disk' => (string) config('import.media_disk', 'public'),
            'path' => $path,
            'original_name' => basename($sourcePath),
            'kind' => $kind,
            'mime' => $mime,
            'size' => $disk->size($path),
            'width' => $width,
            'height' => $height,
            'sha256' => $sha,
            'variants' => $variants ?: null,
            'source_url' => $ok,
            'source_key' => $key,
            'rights_note' => 'Importat de pe site-ul PODREG existent; drepturile de confirmat de proprietar.',
            'is_authentic' => true,
        ]);
        $media->save();
        $this->applyTexts($media, $item, $locale);
        $src->fill(['state' => 'imported', 'content_hash' => $sha, 'imported_at' => now(), 'entity_type' => $media->getMorphClass(), 'entity_id' => $media->id, 'new_path' => $path, 'exception_reason' => null])->save();
        $this->journal->count('media_downloaded');
        $this->journal->info('media', $key, $path, ['sha256' => $sha, 'from' => $ok]);

        return $this->cache[$key] = $media;
    }

    private function applyTexts(Media $media, array $item, string $locale): void
    {
        $dirty = false;
        foreach (['alt' => $item['alt'] ?? null, 'caption' => $item['caption'] ?? null] as $field => $value) {
            $value = trim((string) $value);
            if ($value !== '' && empty(($media->{$field} ?? [])[$locale])) {
                $media->setT($field, $locale, $value);
                $dirty = true;
            }
        }
        if ($dirty) {
            $media->save();
        }
    }

    /** @return array<string,string> */
    private function variants(string $file, string $path, array $info): array
    {
        if (! function_exists('imagecreatefromstring') || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return [];
        }
        if ($info[0] * $info[1] > 60_000_000) {
            return []; // prea mare pentru GD în memorie; variantele se generează ulterior din CMS
        }
        $img = @imagecreatefromstring((string) file_get_contents($file));
        if (! $img) {
            return [];
        }
        $disk = Storage::disk((string) config('import.media_disk', 'public'));
        $out = [];
        $base = preg_replace('/\.[a-z0-9]+$/i', '', $path);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $webp = function_exists('imagewebp');
        foreach (config('import.variant_widths', [480, 960, 1600]) as $w) {
            if ($w >= $info[0]) {
                continue;
            }
            $scaled = imagescale($img, $w, -1, IMG_BICUBIC);
            if (! $scaled) {
                continue;
            }
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);
            ob_start();
            $info[2] === IMAGETYPE_PNG ? imagepng($scaled, null, 6) : ($info[2] === IMAGETYPE_WEBP && $webp ? imagewebp($scaled, null, 82) : imagejpeg($scaled, null, 82));
            $disk->put("$base-$w.$ext", ob_get_clean());
            $out[(string) $w] = "$base-$w.$ext";
            if ($webp && $info[2] !== IMAGETYPE_WEBP) {
                if (! imageistruecolor($scaled)) {
                    imagepalettetotruecolor($scaled);
                }
                ob_start();
                imagewebp($scaled, null, 80);
                $disk->put("$base-$w.webp", ob_get_clean());
                $out["webp_$w"] = "$base-$w.webp";
            }
            imagedestroy($scaled);
        }
        imagedestroy($img);

        return $out;
    }
}
