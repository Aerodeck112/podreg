<?php

namespace App\Domain\Cms;

use App\Models\CatalogItem;

/** "Ce mai lipsește pentru publicare" — shown inside the model form. */
final class PublishChecklist
{
    public const NUMERIC_SPECS = [
        'area_useful_m2' => 'Suprafață utilă', 'area_built_m2' => 'Suprafață construită', 'area_gross_m2' => 'Suprafață desfășurată',
        'area_terrace_m2' => 'Suprafață terasă', 'levels' => 'Niveluri', 'rooms' => 'Camere', 'project_year' => 'Anul lucrării',
    ];

    public function __construct(private readonly Publisher $publisher, private readonly MediaLibrary $media) {}

    /**
     * @param  list<string>|null  $locales  locales intended for publication (defaults to published ones, or RO)
     * @return list<array{key:string, label:string, ok:bool, hint:?string, blocking:bool}>
     */
    public function for(CatalogItem $item, ?array $locales = null): array
    {
        $locales = $locales ?: ($item->published_locales ?: [config('podreg.default_locale')]);
        $item->unsetRelation('media');
        $media = $item->media()->get();
        $images = $media->filter(fn ($m) => $this->media->baseKind($m) === 'image' && $m->pivot->collection !== 'plan');
        $noAlt = $images->filter(fn ($m) => blank($m->t('alt', config('podreg.default_locale'), false)));
        $videos = $media->filter(fn ($m) => $this->media->baseKind($m) === 'video');
        $noPoster = $videos->filter(fn ($m) => ! $m->poster_media_id);

        $out = [];
        $out[] = $this->row('category', 'Categorie aleasă', (bool) $item->category_id, 'Alege categoria în care apare modelul.');
        $out[] = $this->row('photos', 'Cel puțin o fotografie', $images->count() >= 1, 'Încarcă fotografii reale ale lucrării.');
        $out[] = $this->row('alt', 'Text alternativ la toate fotografiile', $images->count() > 0 && $noAlt->isEmpty(),
            $images->isEmpty() ? 'Nu există fotografii.' : $noAlt->count().' fotografii fără text alternativ (fila „Fotografii și video”).');
        if ($videos->isNotEmpty()) {
            $out[] = $this->row('poster', 'Imagine-poster la fiecare video', $noPoster->isEmpty(), 'Un video fără poster încarcă greu pe telefon.');
        }

        $price = $item->prices()->where('kind', 'base')->where('approval_status', 'approved')->orderByDesc('version')->first();
        $out[] = match ($item->price_display) {
            'public' => $this->row('price', 'Preț aprobat', $price !== null && $price->blockReason() === null,
                $price ? 'Prețul aprobat nu mai este valabil (expirat sau ambiguu).' : 'Prețul nu este aprobat. Cere aprobarea unui administrator sau alege „Doar prin e-mail” / „Necesită ofertă”.'),
            'email_only' => $this->row('price', 'Preț: doar prin e-mail (ales explicit)', true, null),
            default => $this->row('price', 'Preț: necesită ofertă (ales explicit)', true, null),
        };

        $sources = $item->spec_sources ?? [];
        $missingSources = [];
        foreach (self::NUMERIC_SPECS as $field => $label) {
            if ($item->getAttribute($field) !== null && blank($sources[$field]['source'] ?? null)) {
                $missingSources[] = $label;
            }
        }
        $out[] = $this->row('sources', 'Sursa fiecărei cifre', $missingSources === [], 'Lipsește sursa pentru: '.implode(', ', $missingSources).'.');

        foreach ($locales as $locale) {
            $missing = $this->publisher->missing($item, $locale);
            $out[] = $this->row('locale_'.$locale, 'Conținut complet în '.config("podreg.locales.{$locale}.name", $locale), $missing === [],
                'Lipsește: '.implode(', ', $missing).'.', blocking: true);
        }

        return $out;
    }

    public function ready(CatalogItem $item, ?array $locales = null): bool
    {
        return collect($this->for($item, $locales))->every(fn ($r) => $r['ok']);
    }

    private function row(string $key, string $label, bool $ok, ?string $hint, bool $blocking = false): array
    {
        return ['key' => $key, 'label' => $label, 'ok' => $ok, 'hint' => $ok ? null : $hint, 'blocking' => $blocking];
    }
}
