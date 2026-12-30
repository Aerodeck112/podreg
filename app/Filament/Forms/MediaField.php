<?php

namespace App\Filament\Forms;

use App\Domain\Cms\MediaLibrary;
use App\Models\Media;
use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Drag-and-drop upload field whose STATE IS A LIST OF `media.id` (not file paths).
 * New files go through MediaLibrary (real type check, sha256 dedupe, responsive variants);
 * removing a file from the field only detaches it — the library keeps the media.
 */
final class MediaField
{
    public const IMAGES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const VIDEOS = ['video/mp4', 'video/webm'];

    public const PLANS = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /**
     * @param  list<string>  $types  accepted MIME types
     */
    public static function make(string $name, string $label, array $types = self::IMAGES, bool $multiple = true): FileUpload
    {
        $kind = in_array('video/mp4', $types, true) ? 'video' : (in_array('application/pdf', $types, true) ? 'pdf' : 'image');

        $field = FileUpload::make($name)
            ->label($label)
            ->disk(MediaLibrary::DISK)
            ->acceptedFileTypes($types)
            ->maxSize(MediaLibrary::maxKilobytes($kind))
            ->fetchFileInformation(false)
            ->openable()
            ->saveUploadedFileUsing(function (TemporaryUploadedFile $file, FileUpload $component): string {
                $media = app(MediaLibrary::class)->store($file, [], $file->getClientOriginalName(), $component->getStatePath());

                return (string) $media->id;
            })
            ->getUploadedFileUsing(function (string $file): ?array {
                $media = ctype_digit($file) ? Media::find((int) $file) : null;
                if (! $media) {
                    return null;
                }
                $preview = $media->poster && str_starts_with((string) $media->mime, 'video/') ? $media->poster : $media;

                return [
                    'name' => $media->original_name ?: basename($media->path),
                    'size' => (int) $media->size,
                    'type' => $preview->mime,
                    'url' => $preview->url(is_array($preview->variants) && isset($preview->variants['480']) ? 480 : null),
                ];
            })
            ->deleteUploadedFileUsing(null);

        if ($multiple) {
            $field->multiple()->reorderable()->appendFiles()->maxFiles(80)->panelLayout('grid')->maxParallelUploads(3);
        }

        return $field;
    }

    /**
     * Dehydrated field state (uuid => "id", list, single id or null) → ordered list of ints.
     *
     * @return list<int>
     */
    public static function ids(mixed $state): array
    {
        $ids = [];
        foreach (is_array($state) ? $state : [$state] as $value) {
            if (is_numeric($value) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function id(mixed $state): ?int
    {
        return self::ids($state)[0] ?? null;
    }

    /** ints → field state (list of strings) */
    public static function state(null|int|array $ids): array
    {
        return array_map('strval', array_values(array_filter((array) $ids)));
    }
}
