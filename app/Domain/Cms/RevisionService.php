<?php

namespace App\Domain\Cms;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Page;
use App\Models\Revision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Editorial history. Kinds: original (imported, always recoverable) | manual | autosave | editorial_proposal | restore.
 * Status: applied | pending_review | rejected.
 * A revision stores a snapshot of CONTENT fields only — never status/publication, SKU, prices or approvals.
 */
final class RevisionService
{
    public const AUTOSAVE_KEEP = 10;

    /** content fields captured per model class */
    private const FIELDS = [
        CatalogItem::class => [
            'category_id', 'package_id', 'construction_type', 'delivery_stage', 'template',
            'slug', 'title', 'summary', 'description', 'blocks', 'seo',
            'area_useful_m2', 'area_built_m2', 'area_gross_m2', 'area_terrace_m2', 'terrace_is_optional', 'levels', 'rooms',
            'dimensions', 'wood_species', 'wood_sections', 'walls', 'insulation', 'joinery', 'finishes', 'destination',
            'project_year', 'project_country', 'project_location', 'location_verified', 'lat', 'lng',
            'includes', 'excludes', 'conditions', 'delivery', 'spec_sources', 'price_display', 'configurator_enabled',
        ],
        Page::class => ['template', 'slug', 'title', 'summary', 'blocks', 'seo'],
        Category::class => ['parent_id', 'template', 'slug', 'title', 'summary', 'blocks', 'seo'],
    ];

    private const NOT_NULL = ['template', 'construction_type', 'delivery_stage', 'slug', 'title', 'location_verified', 'configurator_enabled', 'price_display'];

    public function __construct(private readonly MediaLibrary $media) {}

    public static function supports(Model $model): bool
    {
        return isset(self::FIELDS[$model::class]);
    }

    /** @return list<string> */
    public static function fields(Model|string $model): array
    {
        return self::FIELDS[is_string($model) ? $model : $model::class] ?? [];
    }

    /** Current content snapshot (raw DB values, JSON decoded) + attached media. */
    public function snapshot(Model $model): array
    {
        // an instance created in this request may not carry DB defaults (e.g. location_verified): read the stored row
        if ($model->exists && ! $model->isDirty() && array_diff(self::fields($model), array_keys($model->getAttributes())) !== []) {
            $model = $model->fresh() ?? $model;
        }
        $data = [];
        foreach (self::fields($model) as $field) {
            $value = $model->getAttribute($field);
            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            }
            $data[$field] = $value;
        }
        if (method_exists($model, 'media') && $model->exists) {
            $data['_media'] = $this->media->collections($model);
        }

        return $data;
    }

    /**
     * Store the current state as a revision. Consecutive identical manual snapshots are not duplicated.
     */
    public function record(Model $model, string $kind = 'manual', ?string $note = null, ?int $userId = null): ?Revision
    {
        $data = $this->snapshot($model);
        if ($kind === 'manual') {
            $last = $this->latestApplied($model);
            if ($last && $this->same($last->data, $data)) {
                return $last;
            }
        }

        return $model->revisions()->create([
            'kind' => $kind, 'status' => 'applied', 'data' => $data, 'note' => $note ? mb_substr($note, 0, 255) : null,
            'user_id' => $userId ?? auth()->id(),
        ]);
    }

    /** Keep the imported/initial state. Called before the first change of an entity that has no history yet. */
    public function ensureBaseline(Model $model, ?int $userId = null): void
    {
        if (! $model->exists || $model->revisions()->whereIn('kind', ['original', 'manual', 'restore'])->exists()) {
            return;
        }
        $fresh = $model->fresh();
        if ($fresh) {
            $fresh->revisions()->create([
                'kind' => $fresh->source_key ? 'original' : 'manual', 'status' => 'applied', 'data' => $this->snapshot($fresh),
                'note' => $fresh->source_key ? 'Starea importată, înainte de prima modificare' : 'Starea dinaintea primei modificări',
                'user_id' => $userId ?? auth()->id(),
            ]);
        }
    }

    /**
     * Autosave of the (unsaved) form state. Not applied to the entity; only the newest N are kept.
     *
     * @param  array<string, mixed>  $formData  content fields as edited
     */
    public function autosave(Model $model, array $formData, ?int $userId = null): Revision
    {
        $userId ??= auth()->id();
        $data = Arr::only($formData, self::fields($model));
        $last = $model->revisions()->where('kind', 'autosave')->where('user_id', $userId)->first();
        if ($last && $this->same($last->data, $data)) {
            $last->touch();

            return $last;
        }
        $rev = $model->revisions()->create(['kind' => 'autosave', 'status' => 'applied', 'data' => $data, 'note' => 'Salvare automată', 'user_id' => $userId]);
        $keep = $model->revisions()->where('kind', 'autosave')->orderByDesc('id')->limit(self::AUTOSAVE_KEEP)->pluck('id');
        $model->revisions()->where('kind', 'autosave')->whereNotIn('id', $keep)->delete();

        return $rev;
    }

    /** Importer/editor suggestion that must be explicitly approved or rejected. */
    public function propose(Model $model, array $data, ?string $note = null, ?int $userId = null): Revision
    {
        return $model->revisions()->create([
            'kind' => 'editorial_proposal', 'status' => 'pending_review', 'data' => Arr::only($data, self::fields($model)),
            'note' => $note ? mb_substr($note, 0, 255) : null, 'user_id' => $userId ?? auth()->id(),
        ]);
    }

    /** Apply a pending proposal. The previous state stays recoverable (baseline/manual revision is recorded first). */
    public function approve(Revision $proposal, ?int $userId = null): Model
    {
        if ($proposal->kind !== 'editorial_proposal' || $proposal->status !== 'pending_review') {
            throw new \DomainException('Doar propunerile în așteptare pot fi aprobate.');
        }

        return DB::transaction(function () use ($proposal, $userId) {
            $model = $proposal->revisable;
            $this->ensureBaseline($model, $userId);
            $this->record($model, 'manual', 'Înainte de aprobarea propunerii #'.$proposal->id, $userId);
            $this->apply($model, $this->contentOf($proposal)[0], merge: true);
            $proposal->forceFill(['status' => 'applied', 'reviewed_by' => $userId ?? auth()->id(), 'reviewed_at' => now()])->save();
            $this->record($model, 'manual', 'Propunerea #'.$proposal->id.' aprobată', $userId);
            Audit::log('cms.proposal.approved', $model, null, ['revision_id' => $proposal->id], $userId);

            return $model;
        });
    }

    public function reject(Revision $proposal, ?int $userId = null, ?string $reason = null): void
    {
        if ($proposal->kind !== 'editorial_proposal' || $proposal->status !== 'pending_review') {
            throw new \DomainException('Doar propunerile în așteptare pot fi respinse.');
        }
        $proposal->forceFill([
            'status' => 'rejected', 'reviewed_by' => $userId ?? auth()->id(), 'reviewed_at' => now(),
            'note' => $reason ? mb_substr(trim(($proposal->note ? $proposal->note.' — ' : '').'Respins: '.$reason), 0, 255) : $proposal->note,
        ])->save();
        Audit::log('cms.proposal.rejected', $proposal->revisable, null, ['revision_id' => $proposal->id], $userId);
    }

    /**
     * Restore the entity to a revision's content. Creates a NEW revision of kind `restore`;
     * nothing is deleted from history. Publication state, SKU and prices are untouched.
     */
    public function restore(Revision $revision, ?int $userId = null): Model
    {
        if ($revision->status === 'rejected' || ($revision->kind === 'editorial_proposal' && $revision->status !== 'applied')) {
            throw new \DomainException('Această versiune nu poate fi restaurată. Aprobă întâi propunerea.');
        }

        return DB::transaction(function () use ($revision, $userId) {
            $model = $revision->revisable;
            $this->ensureBaseline($model, $userId);
            $this->record($model, 'manual', 'Înainte de restaurarea versiunii #'.$revision->id, $userId);
            // an autosave holds only the edited fields => merge over current; full snapshots replace content
            [$data, $partial] = $this->contentOf($revision);
            $this->apply($model, $data, merge: $partial || $revision->kind === 'autosave');
            $new = $model->revisions()->create([
                'kind' => 'restore', 'status' => 'applied', 'data' => $this->snapshot($model),
                'note' => 'Restaurat din versiunea #'.$revision->id.' ('.$revision->created_at?->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i').')',
                'user_id' => $userId ?? auth()->id(),
            ]);
            Audit::log('cms.revision.restored', $model, null, ['from_revision' => $revision->id, 'revision' => $new->id], $userId);

            return $model;
        });
    }

    /**
     * Content of a revision in snapshot shape (`field => value`, translatable fields as `{locale: value}`).
     * Revisions written by the site import hold ONE language of the page exactly as found on the old site
     * (`{source_key, locale, title, blocks, seo, proposed?}`); they are mapped to that language only.
     *
     * @return array{0: array<string, mixed>, 1: bool} [data, partial (merge over current content)]
     */
    public function contentOf(Revision $revision): array
    {
        $data = (array) $revision->data;
        if (! isset($data['source_key'], $data['locale']) || ! is_string($data['locale'])) {
            return [$data, false];
        }
        $locale = $data['locale'];
        $model = $revision->revisable;
        $payload = is_array($data['proposed'] ?? null) ? $data['proposed'] : null;
        if ($payload === null) {
            $blocks = is_array($data['blocks'] ?? null) ? $data['blocks'] : [];
            $payload = ['title' => $data['title'] ?? null, 'blocks' => $blocks];
            $seo = array_filter(['title' => $data['seo']['title'] ?? null, 'description' => $data['seo']['description'] ?? null], 'filled');
            if ($seo !== []) {
                $payload['seo'] = array_replace((array) (($model?->seo ?? [])[$locale] ?? []), $seo);
            }
            if ($model && in_array('description', self::fields($model), true)) {
                $html = '';
                foreach (BlockRegistry::normalize($blocks) as $block) {
                    $html .= $block['type'] === 'rich_text' ? (string) $block['data']['html'] : '';
                }
                $payload['description'] = $html !== '' ? $html : null;
            }
        }
        $fields = $model ? self::fields($model) : array_keys($payload);
        $out = [];
        foreach ($payload as $field => $value) {
            if (in_array($field, $fields, true) && $value !== null) {
                $out[$field] = [$locale => $value];
            }
        }

        return [$out, true];
    }

    public function original(Model $model): ?Revision
    {
        return $model->revisions()->where('kind', 'original')->reorder()->orderBy('id')->first();
    }

    public function latestApplied(Model $model): ?Revision
    {
        return $model->revisions()->whereIn('kind', ['original', 'manual', 'restore'])->where('status', 'applied')->reorder()->orderByDesc('id')->first();
    }

    /**
     * Field-by-field comparison. Returns only what differs.
     *
     * @return list<array{key:string, label:string, before:string, after:string, html:string}>
     */
    public function diff(array $before, array $after): array
    {
        $a = $this->flatten($before);
        $b = $this->flatten($after);
        $out = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $key) {
            $x = $a[$key] ?? '';
            $y = $b[$key] ?? '';
            if ($x === $y) {
                continue;
            }
            $out[] = ['key' => $key, 'label' => self::fieldLabel($key), 'before' => $x, 'after' => $y, 'html' => TextDiff::html($x, $y)];
        }

        return $out;
    }

    /** Diff between a revision and the entity's current content (only keys present in the revision). */
    public function diffWithCurrent(Revision $revision): array
    {
        [$data, $partial] = $this->contentOf($revision);
        $current = Arr::only($this->snapshot($revision->revisable), array_keys($data));
        if ($partial) {
            // the revision holds one language only: compare that language, not the others
            foreach ($data as $field => $value) {
                if (is_array($value) && is_array($current[$field] ?? null)) {
                    $current[$field] = Arr::only($current[$field], array_keys($value));
                }
            }
        }

        return $this->diff($current, $data);
    }

    public static function fieldLabel(string $key): string
    {
        static $labels = [
            'title' => 'Titlu', 'slug' => 'Adresă (slug)', 'summary' => 'Rezumat', 'description' => 'Descriere', 'blocks' => 'Blocuri', 'seo' => 'SEO',
            'category_id' => 'Categorie', 'package_id' => 'Pachet', 'template' => 'Șablon', 'construction_type' => 'Tip construcție', 'delivery_stage' => 'Stadiu livrare',
            'area_useful_m2' => 'Suprafață utilă', 'area_built_m2' => 'Suprafață construită', 'area_gross_m2' => 'Suprafață desfășurată', 'area_terrace_m2' => 'Terasă',
            'terrace_is_optional' => 'Terasă opțională', 'levels' => 'Niveluri', 'rooms' => 'Camere', 'dimensions' => 'Dimensiuni', 'wood_species' => 'Esență',
            'wood_sections' => 'Secțiuni', 'walls' => 'Pereți', 'insulation' => 'Izolație', 'joinery' => 'Tâmplărie', 'finishes' => 'Finisaje', 'destination' => 'Destinație',
            'project_year' => 'Anul lucrării', 'project_country' => 'Țara lucrării', 'project_location' => 'Locație', 'location_verified' => 'Locație validată',
            'includes' => 'Incluziuni', 'excludes' => 'Excluderi', 'conditions' => 'Condiții', 'delivery' => 'Livrare', 'spec_sources' => 'Sursa cifrelor',
            'price_display' => 'Afișare preț', 'configurator_enabled' => 'Configurator', '_media' => 'Fotografii și fișiere', 'parent_id' => 'Categorie părinte',
        ];
        $parts = explode('.', $key);
        $label = $labels[$parts[0]] ?? $parts[0];
        if (count($parts) > 1) {
            $rest = array_slice($parts, 1);
            if (isset(config('podreg.locales')[$rest[0]])) {
                $rest[0] = strtoupper($rest[0]);
            }
            $label .= ' › '.implode(' › ', $rest);
        }

        return $label;
    }

    /** Write snapshot data onto the model. $merge=true keeps translations/keys not present in $data. */
    private function apply(Model $model, array $data, bool $merge): void
    {
        $translatable = (fn () => $this->translatable ?? [])->call($model);
        foreach (Arr::only($data, self::fields($model)) as $field => $value) {
            if ($value === null && in_array($field, self::NOT_NULL, true)) {
                continue; // never write NULL into a required column (old or partial snapshots)
            }
            if ($merge && is_array($value) && in_array($field, $translatable, true)) {
                $value = array_replace((array) $model->getAttribute($field), $value);
            }
            $model->setAttribute($field, $value);
        }
        $model->save();
        if (isset($data['_media']) && is_array($data['_media']) && method_exists($model, 'media')) {
            $current = $this->media->collections($model);
            foreach (array_unique(array_merge(array_keys($current), array_keys($data['_media']))) as $collection) {
                $this->media->syncCollection($model, (string) $collection, $data['_media'][$collection] ?? []);
            }
        }
    }

    private function same(?array $a, ?array $b): bool
    {
        return $this->flatten($a ?? []) === $this->flatten($b ?? []);
    }

    /** @return array<string, string> dot-key => comparable text (empty values dropped) */
    private function flatten(array $data): array
    {
        $out = [];
        foreach (Arr::dot($data) as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'da' : 'nu';
            }
            if (is_numeric($value)) {
                // "114.00" and 114 are the same content
                $value = rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
            }
            $out[$key] = (string) $value;
        }
        ksort($out);

        return $out;
    }
}
