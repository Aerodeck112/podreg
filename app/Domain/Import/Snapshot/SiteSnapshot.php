<?php

namespace App\Domain\Import\Snapshot;

use App\Domain\Import\Reports\SourceDestinations;
use App\Domain\Import\Wp\OwnerDecisions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot JSON al rezultatului importului de pe site-ul vechi: permite reproducerea datelor într-o bază nouă fără re-crawl.
 * Entitățile se leagă prin chei stabile (source_key), nu prin ID-uri. Fișierele media NU sunt în snapshot: rămân referite
 * prin source_url + calea locală pe discul „public” (storage/app/public/media/import).
 */
final class SiteSnapshot
{
    public const FILES = ['manifest', 'categories', 'catalog_items', 'pages', 'media', 'mediables', 'prices', 'redirects', 'sources'];

    private const ENTITY_TABLES = ['App\\Models\\Category' => 'categories', 'App\\Models\\CatalogItem' => 'catalog_items', 'App\\Models\\Page' => 'pages'];

    /** Câmpuri ale unui model care nu provin de pe site: nu se suprascriu la încărcare dacă entitatea există deja. */
    public const LOCAL_ITEM_FIELDS = ['price_display', 'configurator_enabled', 'package_id', 'sku', 'is_featured', 'position', 'delivery_stage', 'construction_type', 'template',
        'includes', 'excludes', 'conditions', 'delivery', 'publish_at', 'unpublish_at'];

    public const SPEC_FIELDS = ['area_useful_m2', 'area_built_m2', 'area_gross_m2', 'area_terrace_m2', 'terrace_is_optional', 'levels', 'rooms', 'dimensions', 'wood_species', 'wood_sections',
        'walls', 'insulation', 'joinery', 'finishes', 'destination', 'project_year', 'project_country', 'project_location', 'location_verified', 'lat', 'lng'];

    private const REDIRECT_NOTE = 'Preluat din redirectul existent pe site-ul vechi (import).';

    public static function defaultDir(): string
    {
        return database_path('fixtures/import/site-snapshot');
    }

    // ------------------------------------------------------------------ export

    /** @return array<string,int> număr de rânduri pe fișier */
    public function export(string $dir): array
    {
        File::ensureDirectoryExists($dir);
        $keys = [];
        foreach (self::ENTITY_TABLES as $type => $table) {
            $keys[$type] = DB::table($table)->where('source_key', 'like', 'wp:%')->pluck('source_key', 'id')->all();
        }
        $mediaKeys = DB::table('media')->where('source_key', 'like', 'wpmedia:%')->pluck('source_key', 'id')->all();

        $data = [];
        $data['categories'] = DB::table('categories')->whereIn('id', array_keys($keys['App\\Models\\Category']))->orderBy('source_key')->get()
            ->map(fn ($r) => $this->row($r, ['id', 'parent_id', 'created_at', 'updated_at']) + ['parent_key' => $keys['App\\Models\\Category'][$r->parent_id] ?? null])->all();
        $catCodes = DB::table('categories')->pluck('code', 'id')->all();
        $data['catalog_items'] = DB::table('catalog_items')->whereIn('id', array_keys($keys['App\\Models\\CatalogItem']))->whereNull('deleted_at')->orderBy('source_key')->get()
            ->map(fn ($r) => $this->row($r, ['id', 'category_id', 'package_id', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'])
                + ['category_key' => $keys['App\\Models\\Category'][$r->category_id] ?? null, 'category_code' => $catCodes[$r->category_id] ?? null])->all();
        $data['pages'] = DB::table('pages')->whereIn('id', array_keys($keys['App\\Models\\Page']))->whereNull('deleted_at')->orderBy('source_key')->get()
            ->map(fn ($r) => $this->row($r, ['id', 'created_at', 'updated_at', 'deleted_at']))->all();
        $data['media'] = DB::table('media')->whereIn('id', array_keys($mediaKeys))->orderBy('source_key')->get()
            ->map(fn ($r) => $this->row($r, ['id', 'poster_media_id', 'created_at', 'updated_at']) + ['poster_key' => $mediaKeys[$r->poster_media_id] ?? null])->all();
        $data['mediables'] = DB::table('mediables')->where('meta', 'like', '%"import"%')->orderBy('mediable_type')->orderBy('mediable_id')->orderBy('collection')->orderBy('position')->orderBy('id')->get()
            ->filter(fn ($r) => isset($keys[$r->mediable_type][$r->mediable_id], $mediaKeys[$r->media_id]))
            ->map(fn ($r) => ['entity_type' => $r->mediable_type, 'entity_key' => $keys[$r->mediable_type][$r->mediable_id], 'media_key' => $mediaKeys[$r->media_id],
                'collection' => $r->collection, 'position' => (int) $r->position, 'meta' => json_decode((string) $r->meta, true)])->values()->all();
        $data['prices'] = DB::table('prices')->whereNotNull('raw_source_value')->where('source', 'like', 'http%')->orderBy('source')->orderBy('id')->get()
            ->filter(fn ($r) => isset($keys[$r->priceable_type][$r->priceable_id]))
            ->map(fn ($r) => $this->row($r, ['id', 'priceable_type', 'priceable_id', 'author_id', 'approved_by', 'approved_at', 'created_at', 'updated_at'])
                + ['entity_type' => $r->priceable_type, 'entity_key' => $keys[$r->priceable_type][$r->priceable_id]])->values()->all();
        $data['redirects'] = DB::table('redirects')->whereIn('note', [self::REDIRECT_NOTE, OwnerDecisions::REDIRECT_NOTE_410])->orderBy('from_path')->get()
            ->map(fn ($r) => $this->row($r, ['id', 'hits', 'created_at', 'updated_at']))->all();

        $maps = DB::table('legacy_id_maps')->where(['system' => 'wordpress', 'legacy_table' => 'url'])->get()->keyBy('legacy_id');
        $data['sources'] = DB::table('import_sources')->where('type', 'page')->where('source_key', 'not like', '%/author/%')->orderBy('source_key')->get()
            ->map(function ($r) use ($keys, $maps) {
                $meta = json_decode((string) $r->meta, true) ?: [];

                return ['source_key' => $r->source_key, 'url' => $r->url, 'locale' => $r->locale, 'state' => $r->state, 'http_status' => $r->http_status, 'canonical' => $r->canonical,
                    'redirect_to' => $r->redirect_to, 'content_hash' => $r->content_hash, 'extract_hash' => $r->extract_hash, 'fetched_at' => $r->fetched_at, 'exception_reason' => $r->exception_reason,
                    'exception_kind' => $meta['exception_kind'] ?? null, 'new_path' => $r->new_path, 'in_csv' => (bool) $r->in_csv, 'csv_price_signal' => $r->csv_price_signal,
                    'discovered_via' => json_decode((string) $r->discovered_via, true), 'entity_type' => $r->entity_type, 'entity_key' => $keys[$r->entity_type][$r->entity_id] ?? null,
                    'map_source_hash' => $maps[$r->source_key]->source_hash ?? null, 'map_local_hash' => $maps[$r->source_key]->local_hash ?? null];
            })->all();

        $counts = array_map('count', $data);
        $data['manifest'] = ['format' => 1, 'generated_at' => now()->toIso8601String(), 'origin' => rtrim((string) config('import.base_url'), '/'),
            'note' => 'Rezultatul importului prin crawl public (doar GET). Conținutul este preluat literal de pe site-ul vechi. Fișierele media nu sunt incluse: vezi media.json (source_url + path pe discul public).',
            'counts' => $counts];
        foreach ($data as $name => $rows) {
            File::put($dir.'/'.$name.'.json', json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        return $counts;
    }

    /** Rând DB → tablou; coloanele JSON devin structuri (lizibile în diff). */
    private function row(object $r, array $skip): array
    {
        $out = [];
        foreach ((array) $r as $k => $v) {
            if (in_array($k, $skip, true)) {
                continue;
            }
            if (is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
                $decoded = json_decode($v, true);
                $v = is_array($decoded) ? $decoded : $v;
            }
            $out[$k] = $v;
        }

        return $out;
    }

    // ------------------------------------------------------------------ încărcare

    /**
     * Încarcă snapshotul în baza curentă. Idempotent: potrivire după source_key (apoi după code / sha256), fără duplicate.
     *
     * @return array<string,int>
     */
    public function load(string $dir, bool $asDraft = false): array
    {
        $read = function (string $name) use ($dir): array {
            $file = $dir.'/'.$name.'.json';
            if (! is_file($file)) {
                throw new \RuntimeException("Snapshot incomplet: lipsește $file");
            }

            return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        };
        $stats = ['created' => 0, 'updated' => 0, 'media' => 0, 'mediables' => 0, 'prices' => 0, 'redirects' => 0, 'sources' => 0, 'revisions' => 0];
        $now = now()->format('Y-m-d H:i:s');
        $ids = ['App\\Models\\Category' => [], 'App\\Models\\CatalogItem' => [], 'App\\Models\\Page' => []];

        // media
        $mediaIds = [];
        $posters = [];
        foreach ($read('media') as $row) {
            $posters[$row['source_key']] = $row['poster_key'] ?? null;
            unset($row['poster_key']);
            $existing = DB::table('media')->where('source_key', $row['source_key'])->value('id') ?? DB::table('media')->where('sha256', $row['sha256'])->whereNull('source_key')->value('id');
            $mediaIds[$row['source_key']] = $this->upsert('media', $existing, $row, $now, $stats, false);
            $stats['media']++;
        }
        foreach (array_filter($posters) as $key => $posterKey) {
            DB::table('media')->where('id', $mediaIds[$key])->update(['poster_media_id' => $mediaIds[$posterKey] ?? null]);
        }

        $publish = function (array $row) use ($asDraft): array {
            return $asDraft ? ['status' => 'draft', 'published_locales' => []] + $row : $row;
        };
        $remap = function ($node) use (&$remap, $mediaIds) {
            if (! is_array($node)) {
                return $node;
            }
            if (isset($node['media_key']) && array_key_exists('media_id', $node)) {
                $node['media_id'] = $mediaIds[$node['media_key']] ?? null;
            }
            foreach ($node as $k => $v) {
                $node[$k] = $remap($v);
            }

            return $node;
        };

        // categorii (părinții după copii nu contează: legătura se face la final)
        $parents = [];
        foreach ($read('categories') as $row) {
            $parents[$row['source_key']] = $row['parent_key'] ?? null;
            unset($row['parent_key']);
            $row['blocks'] = $remap($row['blocks'] ?? null);
            $existing = DB::table('categories')->where('source_key', $row['source_key'])->value('id') ?? DB::table('categories')->where('code', $row['code'])->value('id');
            $ids['App\\Models\\Category'][$row['source_key']] = $this->upsert('categories', $existing, $publish($row), $now, $stats);
        }
        foreach (array_filter($parents) as $key => $parentKey) {
            DB::table('categories')->where('id', $ids['App\\Models\\Category'][$key])->update(['parent_id' => $ids['App\\Models\\Category'][$parentKey] ?? null]);
        }
        foreach ($read('catalog_items') as $row) {
            $row['category_id'] = $ids['App\\Models\\Category'][$row['category_key'] ?? ''] ?? DB::table('categories')->where('code', $row['category_code'] ?? '')->value('id');
            unset($row['category_key'], $row['category_code']);
            $row['blocks'] = $remap($row['blocks'] ?? null);
            $existing = DB::table('catalog_items')->where('source_key', $row['source_key'])->value('id') ?? DB::table('catalog_items')->where('code', $row['code'])->value('id');
            if ($existing) {
                $row = $this->keepLocalItemFields($row, DB::table('catalog_items')->where('id', $existing)->first());
            }
            $ids['App\\Models\\CatalogItem'][$row['source_key']] = $this->upsert('catalog_items', $existing, $publish($row) + ['deleted_at' => null], $now, $stats);
        }
        foreach ($read('pages') as $row) {
            $row['blocks'] = $remap($row['blocks'] ?? null);
            $existing = DB::table('pages')->where('source_key', $row['source_key'])->value('id') ?? DB::table('pages')->where('code', $row['code'])->value('id');
            $ids['App\\Models\\Page'][$row['source_key']] = $this->upsert('pages', $existing, $publish($row) + ['deleted_at' => null], $now, $stats);
        }

        // legături media: se înlocuiesc doar cele provenite din import
        foreach ($ids as $type => $byKey) {
            foreach (array_chunk(array_values($byKey), 200) as $chunk) {
                DB::table('mediables')->where('mediable_type', $type)->whereIn('mediable_id', $chunk)->where('meta', 'like', '%"import"%')->delete();
                // doar ciornele de preț provenite din import; un preț aprobat sau public nu se atinge niciodată
                DB::table('prices')->where('priceable_type', $type)->whereIn('priceable_id', $chunk)->whereNotNull('raw_source_value')->where('source', 'like', 'http%')
                    ->where('approval_status', 'draft')->where('is_public', false)->delete();
            }
        }
        foreach ($read('mediables') as $row) {
            $entityId = $ids[$row['entity_type']][$row['entity_key']] ?? null;
            $mediaId = $mediaIds[$row['media_key']] ?? null;
            if ($entityId && $mediaId) {
                DB::table('mediables')->insert(['media_id' => $mediaId, 'mediable_type' => $row['entity_type'], 'mediable_id' => $entityId, 'collection' => $row['collection'],
                    'position' => $row['position'], 'meta' => json_encode($row['meta'] ?: ['import' => true])]);
                $stats['mediables']++;
            }
        }
        foreach ($read('prices') as $row) {
            $entityId = $ids[$row['entity_type']][$row['entity_key']] ?? null;
            if (! $entityId) {
                continue;
            }
            // un preț aprobat deja existent pe model (date pilot, CMS sau o încărcare anterioară) are întâietate: nu adăugăm al doilea
            if (DB::table('prices')->where(['priceable_type' => $row['entity_type'], 'priceable_id' => $entityId, 'kind' => $row['kind'] ?? 'base', 'approval_status' => 'approved'])->exists()) {
                continue;
            }
            $row = ['priceable_type' => $row['entity_type'], 'priceable_id' => $entityId] + array_diff_key($row, ['entity_type' => 1, 'entity_key' => 1]);
            DB::table('prices')->insert($this->encode($this->known('prices', $row)) + ['approved_at' => ($row['approval_status'] ?? '') === 'approved' ? $now : null, 'created_at' => $now, 'updated_at' => $now]);
            $stats['prices']++;
        }
        foreach ($read('redirects') as $row) {
            DB::table('redirects')->updateOrInsert(['from_path' => $row['from_path']], array_diff_key($this->encode($this->known('redirects', $row)), ['from_path' => 1]) + ['updated_at' => $now]);
            $stats['redirects']++;
        }

        // surse + mapări de idempotență (ca un delta ulterior să recunoască entitățile) + revizia „original”
        foreach ($read('sources') as $row) {
            $entityId = $row['entity_key'] ? ($ids[$row['entity_type']][$row['entity_key']] ?? null) : null;
            $meta = array_filter(['exception_kind' => $row['exception_kind'], 'loaded_from_snapshot' => true]);
            $values = ['url' => $row['url'], 'type' => 'page', 'locale' => $row['locale'], 'state' => $row['state'], 'http_status' => $row['http_status'], 'canonical' => $row['canonical'],
                'redirect_to' => $row['redirect_to'], 'content_hash' => $row['content_hash'], 'extract_hash' => $row['extract_hash'], 'fetched_at' => $row['fetched_at'],
                'imported_at' => $entityId ? $now : null, 'exception_reason' => $row['exception_reason'], 'new_path' => $row['new_path'], 'in_csv' => $row['in_csv'], 'csv_price_signal' => $row['csv_price_signal'],
                'discovered_via' => json_encode($row['discovered_via'] ?: []), 'entity_type' => $entityId ? $row['entity_type'] : null, 'entity_id' => $entityId, 'meta' => json_encode($meta), 'updated_at' => $now];
            if (DB::table('import_sources')->where('source_key', $row['source_key'])->exists()) {
                DB::table('import_sources')->where('source_key', $row['source_key'])->update($values);
            } else {
                DB::table('import_sources')->insert(['source_key' => $row['source_key'], 'created_at' => $now] + $values);
            }
            $stats['sources']++;
            if (! $entityId || $row['state'] !== 'imported' || ! $row['map_source_hash']) {
                continue;
            }
            DB::table('legacy_id_maps')->updateOrInsert(['system' => 'wordpress', 'legacy_table' => 'url', 'legacy_id' => $row['source_key']],
                ['model_type' => $row['entity_type'], 'model_id' => $entityId, 'source_hash' => $row['map_source_hash'], 'local_hash' => $row['map_local_hash'], 'updated_at' => $now]);
            $hasOriginal = DB::table('revisions')->where(['revisable_type' => $row['entity_type'], 'revisable_id' => $entityId, 'kind' => 'original'])->pluck('data')
                ->contains(fn ($data) => ((json_decode((string) $data, true) ?: [])['source_url'] ?? null) === $row['url']);
            if (! $hasOriginal) {
                $entity = DB::table(self::ENTITY_TABLES[$row['entity_type']])->where('id', $entityId)->first();
                $fields = [];
                foreach (['slug', 'title', 'summary', 'description', 'blocks', 'seo'] as $f) {
                    if (isset($entity->$f)) {
                        $fields[$f] = (json_decode((string) $entity->$f, true) ?: [])[$row['locale']] ?? null;
                    }
                }
                DB::table('revisions')->insert(['revisable_type' => $row['entity_type'], 'revisable_id' => $entityId, 'kind' => 'original', 'status' => 'applied',
                    'data' => json_encode(['source_url' => $row['url'], 'locale' => $row['locale'], 'raw_sha256' => $row['content_hash'], 'extract_hash' => $row['extract_hash'], 'from_snapshot' => true, 'fields' => $fields], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'note' => 'Original importat de pe site-ul vechi (încărcat din snapshot).', 'created_at' => $now, 'updated_at' => $now]);
                $stats['revisions']++;
            }
        }

        // destinația reală a fiecărui URL sursă + excepțiile explicite pentru conținutul importat și nepublicat (QA M2)
        $stats['destinations'] = array_sum(app(SourceDestinations::class)->sync());

        return $stats;
    }

    /**
     * Entitate deja existentă (seed / pilot / CMS): conținutul de pe site se actualizează, dar câmpurile care NU vin de pe site
     * (decizii comerciale și clasificări confirmate local) rămân cum sunt; o valoare tehnică existentă nu se șterge cu NULL.
     */
    private function keepLocalItemFields(array $row, object $existing): array
    {
        // model încă neatins de un om (afișare implicită, nicio editare în CMS): afișarea prețului urmează importul
        $untouched = ($existing->price_display ?? 'none') === 'none' && ! ($existing->configurator_enabled ?? false) && ($existing->updated_by ?? null) === null;
        foreach (self::LOCAL_ITEM_FIELDS as $field) {
            if (in_array($field, ['price_display', 'configurator_enabled'], true) && $untouched) {
                continue;
            }
            unset($row[$field]);
        }
        $sources = json_decode((string) ($existing->spec_sources ?? ''), true) ?: [];
        foreach (self::SPEC_FIELDS as $field) {
            $localValue = ($existing->$field ?? null) !== null && ($sources[$field]['via'] ?? null) !== 'import';
            if ($localValue || ! isset($row[$field])) {
                unset($row[$field], $row['spec_sources'][$field]); // valoarea locală (sau lipsa uneia din snapshot) nu se suprascrie
            }
        }
        $row['spec_sources'] = array_merge($sources, array_intersect_key((array) ($row['spec_sources'] ?? []), array_flip(self::SPEC_FIELDS)));

        return $row;
    }

    private function upsert(string $table, ?int $existingId, array $row, string $now, array &$stats, bool $count = true): int
    {
        $values = $this->encode($this->known($table, $row));
        if ($existingId) {
            DB::table($table)->where('id', $existingId)->update($values + ['updated_at' => $now]);
            $stats['updated'] += $count ? 1 : 0;

            return $existingId;
        }
        $stats['created'] += $count ? 1 : 0;

        return (int) DB::table($table)->insertGetId($values + ['created_at' => $now, 'updated_at' => $now]);
    }

    /** Doar coloanele care există în schema curentă (snapshotul rămâne încărcabil dacă schema evoluează). */
    private function known(string $table, array $row): array
    {
        static $columns = [];
        $columns[$table] ??= array_flip(Schema::getColumnListing($table));

        return array_intersect_key($row, $columns[$table]);
    }

    private function encode(array $row): array
    {
        return array_map(fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (is_bool($v) ? (int) $v : $v), $row);
    }
}
