<?php

namespace App\Domain\Import\Wp;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Support\ImportJournal;
use App\Domain\Import\Support\RawArchive;
use App\Domain\Import\Support\UrlTool;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\LegacyIdMap;
use App\Models\Media;
use App\Models\Page;
use App\Models\Price;
use App\Models\Redirect;
use App\Models\Revision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Importă o sursă WordPress în entitățile comune, ca draft, idempotent:
 *  - cheie stabilă: legacy_id_maps(system=wordpress, legacy_table=url, legacy_id=source_key);
 *  - source_hash = hash-ul conținutului semantic; local_hash = hash-ul câmpurilor scrise la import;
 *  - entitate editată local (hash diferit) → NU se suprascrie: Revision editorial_proposal / pending_review.
 */
class WpImporter
{
    public const SYSTEM = 'wordpress';

    private SourceFetcher $fetcher;

    private MediaImporter $media;

    public function __construct(private PoliteClient $http, private ImportJournal $journal)
    {
        $this->fetcher = new SourceFetcher($http, $journal);
        $this->media = new MediaImporter($http, $journal);
    }

    /**
     * @param  array{refetch?:bool,media?:bool,video?:bool}  $opts
     * @return string created|updated|unchanged|proposal|exception|error|skipped
     */
    public function import(ImportSource $src, array $opts = []): string
    {
        if ($src->type !== 'page') {
            return 'skipped';
        }
        if ($exclusion = OwnerDecisions::exclusion($src->url)) {
            return $this->exclude($src, $exclusion);
        }
        if ($src->state === 'exception' && ! ($opts['refetch'] ?? false)) {
            $this->redirectFor($src);

            return 'exception';
        }
        $extracted = null;
        if (! ($opts['refetch'] ?? false) && $src->raw_path) {
            $extracted = ($opts['reextract'] ?? false) ? $this->fetcher->extractStored($src) : (RawArchive::readJson(RawArchive::extractPath($src->url)) ?? $this->fetcher->extractStored($src));
        }
        if ($extracted === null) {
            if ($src->state === 'exception') {
                $src->state = 'discovered';
            }
            $extracted = $this->fetcher->fetch($src);
        }
        if ($extracted === null) {
            $this->redirectFor($src);

            return $src->state === 'error' ? 'error' : 'exception';
        }
        // canonical către altă pagină internă → duplicat tehnic
        $canonical = $extracted['seo']['canonical'] ?? null;
        if ($canonical && UrlTool::isInternal($canonical) && UrlTool::sourceKey(UrlTool::absolute($canonical, $src->url) ?? $canonical) !== $src->source_key
            && rtrim(UrlTool::sourceKey($canonical), '/') !== rtrim($src->source_key, '/')) {
            $src->fill(['state' => 'exception', 'exception_reason' => mb_substr('Canonical indică altă pagină: '.$canonical.' — duplicat tehnic, se păstrează doar ținta.', 0, 250)]);
            $src->mergeMeta(['exception_kind' => 'canonical_elsewhere'])->save();

            return 'exception';
        }

        return DB::transaction(fn () => $this->write($src, $extracted, $opts));
    }

    private function write(ImportSource $src, array $x, array $opts): string
    {
        $locale = $src->locale;
        $class = Classifier::classify($src->url);
        $roKey = 'wp:'.UrlTool::pathWithoutLocale($src->url);
        $map = LegacyIdMap::where(['system' => self::SYSTEM, 'legacy_table' => 'url', 'legacy_id' => $src->source_key])->first();

        // traducere: pagina /en/ identică cu RO nu este o traducere
        $translation = null;
        if ($locale !== 'ro') {
            $ro = RawArchive::readJson(RawArchive::extractPath(rtrim((string) config('import.base_url'), '/').UrlTool::pathWithoutLocale($src->url)));
            if ($ro) {
                $translation = self::identicalRatio($ro['text'] ?? '', $x['text'] ?? '');
                $src->mergeMeta(['identical_to_ro_ratio' => $translation]);
                if ($translation >= 0.9) {
                    $roSource = ImportSource::where('source_key', $roKey)->first();
                    $src->fill(['state' => 'exception', 'imported_at' => now(), 'entity_type' => $roSource?->entity_type, 'entity_id' => $roSource?->entity_id, 'new_path' => null,
                        'exception_reason' => 'Pagina /'.$locale.'/ are text '.round($translation * 100).'% identic cu româna (netradusă de TranslatePress) — nu se importă ca traducere; de tradus în CMS.']);
                    $src->mergeMeta(['exception_kind' => 'untranslated'])->save();
                    $this->journal->warn('exception', $src->source_key, $src->exception_reason);

                    return 'exception';
                }
            }
        }

        $model = $map?->model;
        $preexisting = false;
        if (! $model) {
            $model = $this->findExisting($class, $roKey, $src->source_key);
            $preexisting = $model !== null;
        }
        $created = false;
        if (! $model) {
            $model = $this->newEntity($class, $locale === 'ro' ? $src->source_key : $roKey, $src);
            $created = true;
        }
        $payload = $this->payload($model, $class, $x, $locale);
        $original = [
            'source_url' => $src->url, 'source_key' => $src->source_key, 'locale' => $locale, 'fetched_at' => optional($src->fetched_at)->toIso8601String(),
            'raw_sha256' => $src->content_hash, 'raw_path' => $src->raw_path, 'extract_hash' => $x['extract_hash'],
            'title' => $x['title'], 'h1' => $x['h1'], 'seo' => $x['seo'], 'text' => $x['text'], 'blocks' => $x['blocks'], 'prices' => array_column($x['prices'], 'raw'),
        ];

        if ($map && $map->source_hash === $x['extract_hash'] && $model->exists) {
            // reluare: media care a lipsit la rularea anterioară se reîncearcă, dacă entitatea nu a fost editată local
            $this->media->offline = ! ($opts['media'] ?? true);
            if (((! $this->media->offline && $this->hasMissingMedia($x)) || $this->blocksUnlinked($model, $locale)) && self::localHash($model, $locale) === $map->local_hash) {
                $model->setT('blocks', $locale, $this->importMedia($model, $x, $locale, $opts));
                $model->save();
                $map->update(['local_hash' => self::localHash($model->fresh(), $locale)]);
                $this->journal->count('media_retried_pages');
            }
            $this->applySpecs($model, $x, $src, $locale);
            $this->finishSource($src, $model, $class, $locale);
            $this->journal->count('unchanged');

            return 'unchanged';
        }

        $currentHash = $model->exists ? self::localHash($model, $locale) : null;
        // loc gol: ciornă fără conținut sau o limbă încă necompletată (adăugarea unei traduceri nu suprascrie nimic)
        $placeholder = $preexisting && empty(($model->blocks ?? [])[$locale]) && ($model->status === 'draft' || ($locale !== 'ro' && empty(($model->title ?? [])[$locale])));
        $locallyEdited = ($map && $currentHash !== $map->local_hash) || ($preexisting && ! $placeholder);

        if ($locallyEdited) {
            // nu suprascriem: păstrăm originalul recuperabil + propunere editorială de aprobat
            $model->save();
            if (! Revision::where(['revisable_type' => $model->getMorphClass(), 'revisable_id' => $model->id, 'kind' => 'editorial_proposal', 'status' => 'pending_review'])->where('data->extract_hash', $x['extract_hash'])->where('data->locale', $locale)->exists()) {
                Revision::create(['revisable_type' => $model->getMorphClass(), 'revisable_id' => $model->id, 'kind' => 'editorial_proposal', 'status' => 'pending_review',
                    'data' => $original + ['proposed' => $payload], 'note' => mb_substr('Import '.$src->source_key.': sursa s-a schimbat, entitatea are editări locale — de comparat și aprobat.', 0, 255)]);
            }
            $this->saveMap($map, $src, $model, $x['extract_hash'], $map?->local_hash ?? $currentHash);
            $this->finishSource($src, $model, $class, $locale);
            $this->journal->log('info', 'proposal', $src->source_key, 'Editări locale păstrate; creată propunere editorială.');
            $this->journal->count('proposals');

            return 'proposal';
        }

        foreach ($payload as $field => $value) {
            $model->setT($field, $locale, $value);
        }
        $model->save();

        // cu --no-media nu se descarcă nimic, dar blocurile rămân legate de media deja importată
        $this->media->offline = ! ($opts['media'] ?? true);
        $model->setT('blocks', $locale, $this->importMedia($model, $x, $locale, $opts));
        $model->save();
        if ($locale === 'ro' && $model instanceof CatalogItem) {
            $this->prices($model, $x, $src);
        }
        $this->applySpecs($model, $x, $src, $locale);
        Revision::create(['revisable_type' => $model->getMorphClass(), 'revisable_id' => $model->id, 'kind' => 'original', 'status' => 'applied', 'data' => $original,
            'note' => mb_substr(($map ? 'Reimport (delta) ' : 'Import inițial ').$src->source_key, 0, 255)]);
        $this->saveMap($map, $src, $model, $x['extract_hash'], self::localHash($model->fresh(), $locale));
        $this->finishSource($src, $model, $class, $locale);
        $event = $created ? 'created' : 'updated';
        $this->journal->log('info', $event, $src->source_key, class_basename($model).'#'.$model->id.' ['.$locale.']');
        $this->journal->count($event);

        return $event;
    }

    /**
     * Completează câmpurile structurate ale fișei tehnice doar din rânduri etichetate explicit în pagina românească.
     * Nu suprascrie o valoare pusă de altcineva (seed / editor): scrie doar câmpuri goale sau completate anterior tot de import.
     */
    private function applySpecs(Model $model, array $x, ImportSource $src, string $locale): void
    {
        if ($locale !== 'ro' || ! $model instanceof CatalogItem) {
            return;
        }
        $specs = SpecExtractor::fromText((string) ($x['text'] ?? ''));
        $sources = (array) $model->spec_sources;
        $dirty = false;
        foreach ($specs['values'] as $field => $value) {
            $ours = ($sources[$field]['via'] ?? null) === 'import';
            $current = $model->getAttribute($field);
            $empty = $current === null || ($field === 'terrace_is_optional' && ! isset($sources[$field]));
            if (! $empty && ! $ours) {
                continue;
            }
            $source = ['source' => $src->url, 'text' => $specs['sources'][$field], 'via' => 'import', 'checked_at' => null];
            if ($ours && ($sources[$field]['text'] ?? null) === $source['text']) {
                continue; // deja completat din același rând
            }
            $model->setAttribute($field, $value);
            $sources[$field] = $source;
            $dirty = true;
        }
        if ($dirty) {
            $model->spec_sources = $sources;
            $model->timestamps = false;
            $model->save();
            $model->timestamps = true;
            $this->journal->count('specs_filled');
        }
    }

    private function findExisting(array $class, string $roKey, string $key): ?Model
    {
        foreach ([CatalogItem::class, Category::class, Page::class] as $m) {
            $found = $m::query()->whereIn('source_key', array_unique([$roKey, $key]))->first();
            if ($found) {
                return $found;
            }
        }
        $modelClass = ['category' => Category::class, 'catalog_item' => CatalogItem::class, 'page' => Page::class][$class['kind']];

        return $modelClass::query()->where('code', $class['code'])->first();
    }

    private function newEntity(array $class, string $sourceKey, ImportSource $src): Model
    {
        $common = ['code' => $class['code'], 'slug' => [], 'title' => [], 'status' => 'draft', 'published_locales' => [], 'source_key' => $sourceKey];
        if ($class['kind'] === 'category') {
            return new Category($common + ['template' => 'category', 'position' => array_search($class['slug'], array_keys(config('import.categories')), true) ?: 0]);
        }
        if ($class['kind'] === 'catalog_item') {
            $category = $class['category'] ? (Category::where('source_key', 'wp:/'.$class['category'].'/')->first() ?? Category::where('code', $class['category'])->first()) : null;
            if (! $category && $class['category']) {
                $category = Category::create(['code' => $class['category'], 'slug' => ['ro' => $class['category']], 'title' => ['ro' => $class['category']], 'status' => 'draft', 'published_locales' => [], 'source_key' => 'wp:/'.$class['category'].'/']);
            }

            return new CatalogItem($common + [
                'category_id' => $category?->id,
                'construction_type' => $class['construction_type'],
                'delivery_stage' => config('import.default_delivery_stage', 'executed_project'),
                'template' => 'premium_project',
                'path_ro' => $class['path'],
                'price_display' => 'none',
                'configurator_enabled' => false,
                'position' => (int) ($src->meta['csv_id'] ?? 0) ?: (int) $src->id,
                'spec_sources' => ['_import' => ['source' => $src->url, 'note' => 'Tipul construcției dedus din URL; stadiul livrării implicit (de confirmat); specificațiile numerice se completează doar din rânduri etichetate explicit în pagină (vezi sursa fiecărui câmp), nimic dedus.', 'checked_at' => null]],
            ]);
        }

        return new Page($common + ['template' => $class['template'] ?? 'free']);
    }

    /** @return array<string,mixed> câmpurile traductibile scrise pentru limba dată */
    private function payload(Model $model, array $class, array $x, string $locale): array
    {
        $title = $x['title'] ?: ($x['seo']['og']['title'] ?? $class['slug']);
        $summary = null;
        // pagină cu mai multe H1 (listă de produse): primul paragraf aparține primului produs, nu paginii → fără rezumat
        foreach (count($x['h1'] ?? []) > 1 ? [] : $x['blocks'] as $b) {
            if ($b['type'] === 'rich_text' && ($b['html'] ?? '') !== '') {
                $summary = mb_substr(trim(html_entity_decode(strip_tags(preg_replace('#</p>.*#s', '', $b['html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 400);
                if (mb_strlen($summary) > 40) {
                    break;
                }
            }
        }
        $payload = [
            'slug' => $class['slug'],
            'title' => $title,
            'summary' => $summary,
            'blocks' => $x['blocks'],
            'seo' => [
                'title' => $x['seo']['title'] ?: null,
                'description' => $x['seo']['description'] ?: null,
                'legacy_canonical' => $x['seo']['canonical'] ?: null,
                'robots' => $x['seo']['robots'] ?: null,
                'og_title' => $x['seo']['og']['title'] ?? null,
                'og_description' => $x['seo']['og']['description'] ?? null,
                'og_image' => $x['seo']['og']['image'] ?? null,
                'legacy_hreflang' => $x['seo']['hreflang'] ?: null,
            ],
        ];
        if ($model instanceof CatalogItem) {
            $html = '';
            foreach ($x['blocks'] as $b) {
                if ($b['type'] === 'rich_text') {
                    $html .= (isset($b['heading']) ? '<h'.max(2, $b['heading']['level']).'>'.e($b['heading']['text']).'</h'.max(2, $b['heading']['level']).'>' : '').($b['html'] ?? '');
                }
            }
            $payload['description'] = $html !== '' ? $html : null;
        }

        return $payload;
    }

    /** Descarcă media paginii, atașează colecțiile (hero/gallery/plan/video/document) și întoarce blocurile cu media_id. */
    private function importMedia(Model $model, array $x, string $locale, array $opts): array
    {
        $byKey = [];
        foreach ($x['images'] as $img) {
            if (in_array($img['role'], ['og'], true)) {
                continue;
            }
            $media = $this->media->import($img, $locale);
            if ($media) {
                $byKey[$img['key']] = ['media' => $media, 'role' => $img['role']];
            }
        }
        foreach ($x['videos'] as $v) {
            if ($v['provider'] === 'self' && ($opts['video'] ?? true)) {
                $media = $this->media->import(['key' => $v['media_key'], 'url' => $v['url']], $locale, 'video');
                if ($media) {
                    $byKey[$v['media_key']] = ['media' => $media, 'role' => 'video'];
                    if ($v['poster'] && isset($byKey[UrlTool::mediaKey($v['poster'])]) && ! $media->poster_media_id) {
                        $media->update(['poster_media_id' => $byKey[UrlTool::mediaKey($v['poster'])]['media']->id]);
                    }
                }
            }
        }
        foreach ($x['documents'] as $d) {
            if (UrlTool::isInternal($d['url'])) {
                $media = $this->media->import(['key' => $d['media_key'], 'url' => $d['url'], 'caption' => $d['label']], $locale, $d['kind']);
                if ($media) {
                    $byKey[$d['media_key']] = ['media' => $media, 'role' => 'document'];
                }
            }
        }
        $blocks = $x['blocks'];
        $ordered = [];
        foreach ($blocks as &$b) {
            if ($b['type'] === 'gallery') {
                foreach ($b['images'] as &$i) {
                    $i['media_id'] = isset($byKey[$i['media_key']]) ? $byKey[$i['media_key']]['media']->id : null;
                    if ($i['media_id']) {
                        $ordered[$i['media_key']] = $byKey[$i['media_key']];
                    }
                }
                unset($i);
            } elseif ($b['type'] === 'video' && ! empty($b['media_key'])) {
                $b['media_id'] = isset($byKey[$b['media_key']]) ? $byKey[$b['media_key']]['media']->id : null;
            }
        }
        unset($b);
        if ($locale !== 'ro' && DB::table('mediables')->where(['mediable_type' => $model->getMorphClass(), 'mediable_id' => $model->id])->exists()) {
            return $blocks; // colecțiile se construiesc din pagina RO; traducerile adaugă doar alt/legendă
        }
        // reconstruim doar legăturile create de import (cele adăugate manual rămân)
        foreach (DB::table('mediables')->where(['mediable_type' => $model->getMorphClass(), 'mediable_id' => $model->id])->get() as $row) {
            if ((json_decode((string) $row->meta, true)['import'] ?? false) === true) {
                DB::table('mediables')->where('id', $row->id)->delete();
            }
        }
        $position = ['hero' => 0, 'gallery' => 0, 'plan' => 0, 'video' => 0, 'document' => 0];
        $attached = [];
        $attach = function (Media $media, string $collection) use ($model, &$position, &$attached) {
            if (isset($attached[$collection.'#'.$media->id])) {
                return; // aceeași imagine (deduplicată după sha256) nu se atașează de două ori
            }
            $attached[$collection.'#'.$media->id] = true;
            DB::table('mediables')->insert(['media_id' => $media->id, 'mediable_type' => $model->getMorphClass(), 'mediable_id' => $model->id,
                'collection' => $collection, 'position' => $position[$collection]++, 'meta' => json_encode(['import' => true])]);
        };
        $hero = null;
        foreach ($byKey as $entry) {
            if ($entry['role'] === 'background') {
                $hero = $entry['media'];
                break;
            }
        }
        $hero ??= (reset($ordered) ?: null)['media'] ?? null;
        if ($hero) {
            $attach($hero, 'hero');
        }
        foreach ($ordered as $entry) {
            $attach($entry['media'], $entry['role'] === 'plan' ? 'plan' : 'gallery');
        }
        foreach ($byKey as $entry) {
            if ($entry['role'] === 'video' || $entry['role'] === 'document') {
                $attach($entry['media'], $entry['role']);
            }
        }

        return $blocks;
    }

    /** Blocurile salvate au imagini nelegate (fără media_id) deși fișierul există deja în bibliotecă? */
    private function blocksUnlinked(Model $model, string $locale): bool
    {
        $keys = [];
        foreach ((array) (($model->blocks ?? [])[$locale] ?? []) as $b) {
            foreach (($b['type'] ?? '') === 'gallery' ? ($b['images'] ?? []) : [] as $i) {
                if (empty($i['media_id']) && ! empty($i['media_key'])) {
                    $keys[] = $i['media_key'];
                }
            }
        }

        return $keys && (Media::whereIn('source_key', $keys)->exists() || ImportSource::whereIn('source_key', $keys)->where('state', 'imported')->whereNotNull('entity_id')->exists());
    }

    private function hasMissingMedia(array $x): bool
    {
        $keys = array_column(array_filter($x['images'], fn ($i) => $i['role'] !== 'og' && UrlTool::isInternal($i['url'])), 'key');
        foreach ($x['videos'] as $v) {
            if ($v['provider'] === 'self' && UrlTool::isInternal($v['url'])) {
                $keys[] = $v['media_key'];
            }
        }
        if (! $keys) {
            return false;
        }
        $done = ImportSource::whereIn('source_key', $keys)->where('state', 'imported')->count() + ImportSource::whereIn('source_key', $keys)->where('state', 'exception')->count();

        return $done < count(array_unique($keys));
    }

    /** Prețurile din pagină intră ca text brut + valoare analizată; niciodată publice sau aprobate automat. */
    private function prices(CatalogItem $item, array $x, ImportSource $src): void
    {
        $many = count($x['prices']) > 1;
        foreach ($x['prices'] as $p) {
            $raw = mb_substr($p['raw'], 0, 120);
            $exists = Price::where(['priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id, 'raw_source_value' => $raw])->where('source', $src->url)->exists();
            if ($exists) {
                continue;
            }
            $ambiguity = $p['ambiguity'];
            $amount = $p['amount_minor'];
            $notes = [];
            if ($many) {
                $notes[] = 'Pagina conține mai multe sume; de stabilit care este prețul de bază.';
            }
            if ($src->csv_price_signal && self::digits($src->csv_price_signal) !== self::digits($raw)) {
                $notes[] = 'Diferă de semnalul din inventarul CSV („'.$src->csv_price_signal.'”).';
            }
            if ($notes) {
                $ambiguity = trim(($ambiguity ? $ambiguity.' ' : '').implode(' ', $notes));
                $amount = null;
            }
            $price = Price::create([
                'priceable_type' => $item->getMorphClass(), 'priceable_id' => $item->id, 'kind' => 'base',
                'amount_minor' => $ambiguity ? null : $amount,
                'currency' => $p['currency'] ?? 'XXX',
                'basis' => 'fixed', 'vat_mode' => $p['vat_mode'] ?? 'unknown', 'is_from' => (bool) ($p['is_from'] ?? false), 'is_public' => false,
                'approval_status' => 'draft', 'raw_source_value' => $raw, 'ambiguity' => $ambiguity ? mb_substr($ambiguity, 0, 255) : null,
                'source' => $src->url,
                'conditions' => ['ro' => ['context' => $p['context'], 'candidates_minor' => $p['candidates'], 'asterisk_notes' => $p['has_asterisk'] ? $x['asterisk_notes'] : []]],
            ]);
            $this->journal->count('prices');
            // decizia proprietarului (2026-12-31): valorile de pe site, separator de mii → aprobat; restul cer în continuare un om
            $confirmed = new ConfirmedPrices;
            if ($confirmed->approve($price)) {
                $this->journal->count('prices_approved');
                $confirmed->showOn($item);
            }
        }
    }

    /**
     * Pagină exclusă prin decizia proprietarului: nu se importă; dacă a fost importată anterior, entitatea creată de import se
     * șterge (cu legăturile ei), iar pentru paginile demo adresa veche primește 410 Gone. Fișierele media rămân în bibliotecă.
     *
     * @param  array{kind:string, reason:string}  $exclusion
     */
    private function exclude(ImportSource $src, array $exclusion): string
    {
        $map = LegacyIdMap::where(['system' => self::SYSTEM, 'legacy_table' => 'url', 'legacy_id' => $src->source_key])->first();
        $model = $map?->model;
        if ($model && $model->source_key === 'wp:'.UrlTool::pathWithoutLocale($src->url)) {
            if ($src->locale === 'ro') {
                DB::table('mediables')->where(['mediable_type' => $model->getMorphClass(), 'mediable_id' => $model->id])->delete();
                Revision::where(['revisable_type' => $model->getMorphClass(), 'revisable_id' => $model->id])->delete();
                Price::where(['priceable_type' => $model->getMorphClass(), 'priceable_id' => $model->id])->delete();
                LegacyIdMap::where(['system' => self::SYSTEM, 'model_type' => $model->getMorphClass(), 'model_id' => $model->id])->delete();
                method_exists($model, 'forceDelete') ? $model->forceDelete() : $model->delete();
                $this->journal->count('entities_removed');
            } else {
                $map->delete();
            }
        }
        $src->fill(['state' => 'exception', 'exception_reason' => $exclusion['reason'], 'entity_type' => null, 'entity_id' => null, 'new_path' => null, 'imported_at' => now(),
            'meta' => ['exception_kind' => $exclusion['kind']] + (array) $src->meta])->save();
        if ($exclusion['kind'] === 'removed') {
            $from = rtrim($src->path(), '/').'/';
            Redirect::updateOrCreate(['from_path' => $from], ['to_path' => null, 'status' => 410, 'is_active' => true, 'note' => OwnerDecisions::REDIRECT_NOTE_410]);
        }

        return 'exception';
    }

    private function redirectFor(ImportSource $src): void
    {
        if (($src->meta['exception_kind'] ?? null) !== 'redirect' || empty($src->meta['redirect_final'])) {
            return;
        }
        $final = $src->meta['redirect_final'];
        $from = $src->path();
        $to = (string) parse_url($final, PHP_URL_PATH);
        if (! UrlTool::isInternal($final) || rtrim($from, '/') === rtrim($to, '/') || (int) ($src->meta['redirect_final_status'] ?? 0) !== 200 || str_contains($from, '.')) {
            return;
        }
        // fără lanțuri: ținta este destinația finală deja rezolvată
        Redirect::firstOrCreate(['from_path' => $from], ['to_path' => $to, 'status' => 301, 'is_active' => true, 'note' => 'Preluat din redirectul existent pe site-ul vechi (import).']);
        $src->new_path = $to;
        $src->save();
    }

    private function saveMap(?LegacyIdMap $map, ImportSource $src, Model $model, string $sourceHash, ?string $localHash): void
    {
        $map ??= new LegacyIdMap(['system' => self::SYSTEM, 'legacy_table' => 'url', 'legacy_id' => $src->source_key]);
        $map->fill(['model_type' => $model->getMorphClass(), 'model_id' => $model->id, 'source_hash' => $sourceHash, 'local_hash' => $localHash])->save();
    }

    private function finishSource(ImportSource $src, Model $model, array $class, string $locale): void
    {
        $prefix = config('import.locales')[$locale] ?? '';
        $src->fill(['state' => 'imported', 'imported_at' => now(), 'entity_type' => $model->getMorphClass(), 'entity_id' => $model->id, 'exception_reason' => null,
            'meta' => array_diff_key((array) $src->meta, ['exception_kind' => 1]),
            'new_path' => '/'.trim(($prefix !== '' ? $prefix.'/' : '').$class['path'], '/').($class['path'] === '' && $prefix === '' ? '' : '/')])->save();
    }

    public static function localHash(Model $model, string $locale): string
    {
        $data = [];
        foreach (['slug', 'title', 'summary', 'description', 'blocks', 'seo'] as $f) {
            $value = $model->getAttribute($f);
            $data[$f] = is_array($value) ? ($value[$locale] ?? null) : null;
        }

        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /** Ponderea rândurilor de text din B care apar identic în A. */
    public static function identicalRatio(string $a, string $b): float
    {
        $la = array_flip(array_filter(array_map('trim', explode("\n", $a)), fn ($l) => mb_strlen($l) > 12));
        $lb = array_filter(array_map('trim', explode("\n", $b)), fn ($l) => mb_strlen($l) > 12);
        if (! $lb) {
            return $la ? 0.0 : 1.0;
        }
        $same = count(array_filter($lb, fn ($l) => isset($la[$l])));

        return round($same / count($lb), 3);
    }

    private static function digits(string $s): string
    {
        return preg_replace('/\D/', '', $s).'|'.(preg_match('/lei|ron/i', $s) ? 'RON' : (preg_match('/eur|€/i', $s) ? 'EUR' : ''));
    }
}
