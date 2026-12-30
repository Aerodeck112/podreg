<?php

namespace App\Filament\Forms;

use App\Domain\Cms\HtmlSanitizer;
use App\Domain\Cms\MediaLibrary;
use App\Filament\Support\Cms;
use App\Models\Media;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Details of one media file: alt/caption per language, focal point, rights, poster, subtitles, replace. */
final class MediaForm
{
    public static function schema(bool $withCollection = false): array
    {
        $isVideo = fn (?Media $record) => $record && str_starts_with((string) $record->mime, 'video/');
        $isImage = fn (?Media $record) => $record && str_starts_with((string) $record->mime, 'image/');

        return array_values(array_filter([
            $withCollection ? Translatable::editorOnly([
                Select::make('collection')->label('Secțiune')->options(MediaLibrary::COLLECTIONS)->required()->selectablePlaceholder(false),
            ]) : null,
            Translatable::make('alt', 'Text alternativ', fn (string $l) => TextInput::make($l)->maxLength(200),
                helperText: 'Ce se vede în imagine, pentru cititoare de ecran și Google. Nu „poza 1”.'),
            Translatable::make('caption', 'Legendă', fn (string $l) => TextInput::make($l)->maxLength(300)),
            Translatable::editorOnly([
                ViewField::make('focal')->label('Punct focal')->view('filament.cms.focal-point')
                    ->viewData(fn (?Media $record) => ['url' => $record?->url(isset($record->variants['960']) ? 960 : null)])
                    ->helperText('Apasă pe partea importantă a imaginii: rămâne vizibilă când fotografia este decupată pe telefon.')
                    ->visible($isImage),
                MediaField::make('poster', 'Imagine-poster', MediaField::IMAGES, multiple: false)
                    ->helperText('Obligatorie pentru video: se afișează până pornește filmul.')->visible($isVideo),
                Repeater::make('subtitles')->label('Subtitrări')->schema([
                    Select::make('lang')->label('Limbă')->options(Cms::locales())->required(),
                    FileUpload::make('path')->label('Fișier .vtt')->disk(MediaLibrary::DISK)->directory('media/subtitles')
                        ->acceptedFileTypes(['text/vtt', 'text/plain', '.vtt'])->maxSize(512)->required(),
                ])->columns(2)->defaultItems(0)->addActionLabel('Adaugă subtitrare')->visible($isVideo),
                Section::make('Sursă și drepturi')->schema([
                    TextInput::make('rights_note')->label('Drepturi / autor')->maxLength(255)->placeholder('ex. fotografie proprie PODREG, 2024'),
                    TextInput::make('source_url')->label('Adresa sursei')->url()->maxLength(1000),
                    Toggle::make('is_authentic')->label('Fotografie autentică a lucrării')
                        ->helperText('Debifează pentru randări, imagini de stoc sau generate. Acestea nu se prezintă ca lucrări reale.'),
                ])->compact()->collapsible(),
                FileUpload::make('replace_file')->label('Înlocuiește fișierul')->storeFiles(false)
                    ->acceptedFileTypes(MediaLibrary::acceptedMimes())->maxSize(MediaLibrary::maxKilobytes('video'))
                    ->helperText('Fișierul nou apare peste tot unde este folosit cel vechi. Textele și setările se păstrează.'),
            ]),
        ]));
    }

    public static function fill(Media $media, ?string $collection = null): array
    {
        return [
            'collection' => $collection,
            'alt' => $media->alt ?? [], 'caption' => $media->caption ?? [],
            'focal' => ['x' => $media->focal_x, 'y' => $media->focal_y],
            'poster' => MediaField::state($media->poster_media_id),
            'subtitles' => $media->subtitles ?? [],
            'rights_note' => $media->rights_note, 'source_url' => $media->source_url, 'is_authentic' => $media->is_authentic,
        ];
    }

    /** Save the details form (already dehydrated). Translators may change only non-RO alt/caption. */
    public static function save(Media $media, array $data): Media
    {
        $library = app(MediaLibrary::class);
        foreach (['alt', 'caption'] as $field) {
            if (! is_array($data[$field] ?? null)) {
                continue;
            }
            $value = (array) $media->getAttribute($field);
            foreach ($data[$field] as $locale => $text) {
                if (! isset(Cms::locales()[$locale]) || ! Cms::canEditLocale($locale)) {
                    continue;
                }
                $value[$locale] = filled($text) ? HtmlSanitizer::text((string) $text) : null;
            }
            $media->setAttribute($field, array_filter($value, fn ($v) => filled($v)));
        }
        if (Cms::canEdit()) {
            if (is_array($data['focal'] ?? null) && array_key_exists('x', $data['focal'])) {
                $clamp = fn ($v) => $v === null || $v === '' ? null : max(0, min(1, round((float) $v, 4)));
                $media->focal_x = $clamp($data['focal']['x']);
                $media->focal_y = $clamp($data['focal']['y'] ?? null);
            }
            foreach (['rights_note', 'source_url'] as $k) {
                if (array_key_exists($k, $data)) {
                    $media->{$k} = filled($data[$k]) ? $data[$k] : null;
                }
            }
            if (array_key_exists('is_authentic', $data)) {
                $media->is_authentic = (bool) $data['is_authentic'];
            }
            if (array_key_exists('subtitles', $data)) {
                $media->subtitles = array_values(array_filter(array_map(
                    fn ($s) => is_array($s) && filled($s['path'] ?? null) ? ['lang' => $s['lang'] ?? 'ro', 'path' => is_array($s['path']) ? reset($s['path']) : $s['path']] : null,
                    (array) $data['subtitles'],
                ))) ?: null;
            }
            if (array_key_exists('poster', $data) && str_starts_with((string) $media->mime, 'video/')) {
                $posterId = MediaField::id($data['poster']);
                $library->setPoster($media, $posterId ? Media::find($posterId) : null);
            }
            $file = $data['replace_file'] ?? null;
            $file = is_array($file) ? reset($file) : $file;
            if ($file instanceof TemporaryUploadedFile) {
                $library->replace($media, $file, $file->getClientOriginalName(), 'mountedActions.0.data.replace_file');
            }
        }
        $media->save();

        return $media;
    }
}
