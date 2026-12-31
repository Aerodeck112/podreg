<?php

namespace App\Domain\Import\Reports;

use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Support\RawArchive;
use App\Domain\Import\Support\UrlTool;
use App\Domain\Import\Wp\Classifier;
use App\Domain\Import\Wp\WpImporter;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\LegacyIdMap;
use App\Models\Media;
use App\Models\Page;
use App\Models\Price;
use App\Models\Redirect;
use App\Models\Revision;

/**
 * Reconcilierea migrării: URL vechi → entitate → URL nou → HTTP → canonical → traduceri; media lipsă;
 * diferențe de text și preț; linkuri rupte; formulare; anomalii editoriale. Scrie CSV + Markdown.
 */
class Reconciler
{
    /** @param null|callable(string):?int $verifyNew  întoarce statusul HTTP al noii aplicații pentru o cale (opțional) */
    public function run(bool $write = true, ?callable $verifyNew = null): array
    {
        app(SourceDestinations::class)->sync(); // destinația reală + excepțiile „importat, nepublicat” înainte de raport
        $sources = ImportSource::orderBy('type')->orderBy('locale', 'desc')->orderBy('source_key')->get();
        $pages = $sources->where('type', 'page');
        $byKey = $sources->keyBy('source_key');
        $maps = LegacyIdMap::where('system', WpImporter::SYSTEM)->get()->keyBy('legacy_id');

        $urlRows = $anomalies = $priceRows = $broken = $forms = $textRows = $unresolved = [];
        $referenced = [];
        $externalLinks = [];
        $titles = [];
        $descriptions = [];

        foreach ($pages as $src) {
            $entity = $src->entity_type && $src->entity_id ? $src->entity : null;
            $translations = [];
            if ($entity) {
                foreach (array_keys(config('import.locales')) as $loc) {
                    if (! empty(($entity->title ?? [])[$loc])) {
                        $translations[] = $loc.(in_array($loc, $entity->published_locales ?? [], true) ? '(publicat)' : '(draft)');
                    }
                }
            }
            $newHttp = ($verifyNew && $src->new_path) ? $verifyNew($src->new_path) : null;
            $resolution = match (true) {
                SourceDestinations::isException($src) && $src->state === 'imported' => 'importat, nepublicat (excepție)',
                $src->state === 'imported' => 'importat',
                $src->state === 'exception' => 'excepție',
                default => 'NEREZOLVAT',
            };
            if ($resolution === 'NEREZOLVAT') {
                $unresolved[] = ['url' => $src->url, 'state' => $src->state, 'reason' => $src->exception_reason ?? 'nepreluat / neimportat încă'];
            }
            $urlRows[] = [
                'url_vechi' => $src->url, 'cheie_sursa' => $src->source_key, 'limba' => $src->locale, 'descoperit_prin' => implode(' ', $src->discovered_via ?? []),
                'in_csv' => $src->in_csv ? 'da' : 'nu', 'http_vechi' => $src->http_status, 'canonical_vechi' => $src->canonical, 'redirect_vechi' => $src->redirect_to,
                'rezolvare' => $resolution, 'entitate' => $entity ? class_basename($entity).'#'.$entity->id.' ('.$entity->code.')' : '', 'stare_entitate' => $entity->status ?? '',
                'url_nou' => $src->new_path, 'http_nou' => $newHttp ?? ($src->new_path ? 'neverificat' : ''), 'traduceri' => implode(' ', $translations),
                'exceptie' => $src->exception_reason, 'sha256_brut' => $src->content_hash, 'arhiva' => $src->raw_path,
            ];
            $x = $src->raw_path ? RawArchive::readJson(RawArchive::extractPath($src->url)) : null;
            if (! $x) {
                continue;
            }
            $class = Classifier::classify($src->url);
            $isItem = $class['kind'] === 'catalog_item';
            $ruleException = ($src->meta['exception_kind'] ?? null) === 'rule';
            if (! $ruleException) {
                foreach (AnomalyScanner::page($x, $src->in_csv ? (string) $src->csv_price_signal : ($isItem && $src->locale === 'ro' ? null : null), $isItem) as $a) {
                    if ($a['code'] === 'form_found') {
                        $forms[] = ['url' => $src->url, 'detalii' => $a['message'], 'campuri' => $a['evidence'] ?? ''];

                        continue;
                    }
                    if ($src->locale !== 'ro' && str_starts_with($a['code'], 'price_')) {
                        continue; // prețurile se reconciliază pe pagina RO
                    }
                    $anomalies[] = ['url' => $src->url, 'cod' => $a['code'], 'severitate' => $a['severity'], 'mesaj' => $a['message'], 'dovada' => $a['evidence'] ?? ''];
                }
                if ($src->locale === 'ro' && ($isItem || $src->in_csv) && ($x['prices'] || $src->csv_price_signal)) {
                    $pageRaw = array_column($x['prices'], 'raw');
                    $match = $src->csv_price_signal ? in_array(AnomalyScanner::normalizePrice($src->csv_price_signal), array_map([AnomalyScanner::class, 'normalizePrice'], $pageRaw), true) : null;
                    $priceRows[] = [
                        'url' => $src->url, 'semnal_csv' => $src->csv_price_signal, 'pret_in_pagina' => implode(' | ', $pageRaw),
                        'moneda' => implode(' ', array_unique(array_filter(array_column($x['prices'], 'currency')))),
                        'tva' => implode(' ', array_unique(array_column($x['prices'], 'vat_mode'))),
                        'asterisc' => array_filter(array_column($x['prices'], 'has_asterisk')) ? 'da' : 'nu',
                        'nota_asterisc' => mb_substr($x['asterisk_notes'][0] ?? '', 0, 200),
                        'ambiguitate' => mb_substr(implode(' ‖ ', array_filter(array_column($x['prices'], 'ambiguity'))), 0, 250),
                        'verdict' => match (true) {
                            ! $src->in_csv => 'pagină în afara inventarului CSV',
                            $match === true => 'coincide cu CSV (ca text); valoarea rămâne de confirmat',
                            $match === false && ! $pageRaw => 'CSV are semnal, pagina nu are preț',
                            $match === false => 'DIFERĂ de CSV',
                            $pageRaw !== [] => 'preț în pagină, CSV fără semnal',
                            default => 'fără preț',
                        },
                    ];
                }
                if ($src->locale === 'ro' && $src->state === 'imported') {
                    if ($x['title']) {
                        $titles[mb_strtolower($x['title'])][] = $src->url;
                    }
                    if (! empty($x['seo']['description'])) {
                        $descriptions[$x['seo']['description']][] = $src->url;
                    }
                }
            }
            foreach ($x['images'] as $img) {
                $referenced[$img['key']][] = $src->path();
            }
            foreach (array_merge($x['videos'], $x['documents']) as $m) {
                if (! empty($m['media_key'])) {
                    $referenced[$m['media_key']][] = $src->path();
                }
            }
            if ($ruleException) {
                continue;
            }
            foreach ($x['links'] as $l) {
                if ($l['area'] === 'contact') {
                    continue;
                }
                if (! $l['internal']) {
                    $externalLinks[$l['url']][] = $src->path();

                    continue;
                }
                if (UrlTool::isAsset($l['url'])) {
                    continue;
                }
                $target = $byKey[UrlTool::sourceKey($l['url'])] ?? null;
                $kind = $target->meta['exception_kind'] ?? null;
                if ($target && ($target->http_status >= 400 || $kind === 'http_error')) {
                    $broken[$l['url'].'|'.$l['area']] ??= ['link' => $l['url'], 'text' => $l['text'], 'zona' => $l['area'], 'http' => $target->http_status, 'problema' => 'link rupt (HTTP '.$target->http_status.')', 'gasit_in' => $src->url, 'nr_pagini' => 0];
                    $broken[$l['url'].'|'.$l['area']]['nr_pagini']++;
                } elseif ($target && $kind === 'redirect' && rtrim($target->path(), '/') !== rtrim((string) parse_url((string) ($target->meta['redirect_final'] ?? ''), PHP_URL_PATH), '/')) {
                    $broken[$l['url'].'|'.$l['area']] ??= ['link' => $l['url'], 'text' => $l['text'], 'zona' => $l['area'], 'http' => $target->http_status, 'problema' => 'link către redirect → '.($target->meta['redirect_final'] ?? ''), 'gasit_in' => $src->url, 'nr_pagini' => 0];
                    $broken[$l['url'].'|'.$l['area']]['nr_pagini']++;
                }
            }
            // diferențe de text: starea locală față de ce a scris importul
            if ($entity && ($map = $maps[$src->source_key] ?? null)) {
                $current = WpImporter::localHash($entity, $src->locale);
                $pending = Revision::where(['revisable_type' => $entity->getMorphClass(), 'revisable_id' => $entity->id, 'kind' => 'editorial_proposal', 'status' => 'pending_review'])->count();
                $coverage = $x['raw_text_length'] > 0 ? round(mb_strlen($x['text']) / $x['raw_text_length'], 2) : null;
                $textRows[] = [
                    'url' => $src->url, 'entitate' => class_basename($entity).'#'.$entity->id, 'limba' => $src->locale,
                    'sursa_vs_import' => $map->source_hash === $src->extract_hash ? 'identic cu ultima preluare' : 'sursa s-a schimbat de la import',
                    'local_vs_import' => $current === $map->local_hash ? 'neschimbat local' : 'EDITAT LOCAL (nu se suprascrie)',
                    'propuneri_in_asteptare' => $pending, 'caractere_text' => mb_strlen($x['text']), 'acoperire_text' => $coverage,
                    'identic_cu_ro' => $src->meta['identical_to_ro_ratio'] ?? '',
                ];
            }
        }
        // titluri / descrieri duplicate
        foreach ($titles as $title => $urls) {
            if (count($urls) > 1) {
                $anomalies[] = ['url' => $urls[0], 'cod' => 'title_duplicate', 'severitate' => 'medium', 'mesaj' => 'Același titlu pe '.count($urls).' pagini.', 'dovada' => $title.' → '.implode(' , ', array_map(fn ($u) => parse_url($u, PHP_URL_PATH), $urls))];
            }
        }
        foreach ($descriptions as $d => $urls) {
            if (count($urls) > 1) {
                $anomalies[] = ['url' => $urls[0], 'cod' => 'meta_description_duplicate', 'severitate' => 'low', 'mesaj' => 'Aceeași meta description pe '.count($urls).' pagini.', 'dovada' => mb_substr($d, 0, 120).' → '.implode(' , ', array_map(fn ($u) => parse_url($u, PHP_URL_PATH), $urls))];
            }
        }
        // anomalii la nivel de site
        $home = RawArchive::readJson(RawArchive::extractPath(rtrim((string) config('import.base_url'), '/').'/'));
        if ($home) {
            foreach (AnomalyScanner::site($home) as $a) {
                $anomalies[] = ['url' => rtrim((string) config('import.base_url'), '/').'/ (subsol / meniu, pe toate paginile)', 'cod' => $a['code'], 'severitate' => $a['severity'], 'mesaj' => $a['message'], 'dovada' => $a['evidence'] ?? ''];
            }
        }
        // prețuri inconsecvente între pagini (aceeași destinație, sume diferite pe pagina de listare)
        $itemPrices = [];
        foreach ($priceRows as $r) {
            $itemPrices[parse_url($r['url'], PHP_URL_PATH)] = $r['pret_in_pagina'];
        }
        $currencyCount = array_count_values(array_filter(array_map(fn ($r) => $r['moneda'], $priceRows)));
        // prețuri importate
        $priceStats = ['total' => Price::count(), 'ambigue' => Price::whereNotNull('ambiguity')->count(), 'publice' => Price::where('is_public', true)->count(), 'aprobate' => Price::where('approval_status', 'approved')->count()];

        // media
        $mediaRows = [];
        foreach ($sources->where('type', 'media') as $m) {
            $used = array_values(array_unique($referenced[$m->source_key] ?? []));
            $status = match (true) {
                $m->state === 'imported' => isset($m->meta['duplicate_of']) ? 'importat (duplicat sha256 → '.$m->meta['duplicate_of'].')' : 'importat',
                $m->state === 'exception' => 'excepție',
                $m->state === 'error' => 'LIPSĂ',
                $used === [] => 'neutilizat în pagini',
                default => 'NEDESCĂRCAT',
            };
            $mediaRows[] = ['cheie' => $m->source_key, 'url' => $m->url, 'stare' => $status, 'http' => $m->http_status, 'cale_noua' => $m->new_path, 'sha256' => $m->content_hash,
                'folosit_in' => implode(' ', array_slice($used, 0, 6)), 'nr_pagini' => count($used), 'motiv' => $m->exception_reason ?? ($used === [] && $m->state === 'discovered' ? 'În biblioteca media (REST), dar nefolosit în nicio pagină publică preluată — se preia din exportul uploads al proprietarului, dacă este necesar.' : ''),
                'alt_wp' => $m->meta['alt'] ?? '', 'atasat_la_wp_id' => $m->meta['attached_to'] ?? ''];
        }
        $mediaCounts = array_count_values(array_map(fn ($r) => preg_replace('/ \(.*/', '', $r['stare']), $mediaRows));

        $summary = [
            'generated_at' => now()->toIso8601String(),
            'canonical' => (RawArchive::readJson('reports/discover-facts.json') ?? [])['canonical_origin'] ?? null,
            'pages_total' => $pages->count(),
            'pages_by_state' => $pages->groupBy(fn ($s) => $s->locale.':'.$s->state)->map->count()->all(),
            'csv_total' => $pages->where('in_csv', true)->count(),
            'csv_imported' => $pages->where('in_csv', true)->where('state', 'imported')->count(),
            'discovered_outside_csv' => $pages->where('in_csv', false)->count(),
            'unresolved' => $unresolved,
            'exceptions' => $pages->filter(fn ($s) => SourceDestinations::isException($s))->map(fn ($s) => ['url' => $s->url, 'reason' => $s->exception_reason, 'kind' => $s->meta['exception_kind'] ?? ''])->values()->all(),
            'entities' => ['categories' => Category::whereNotNull('source_key')->count(), 'catalog_items' => CatalogItem::whereNotNull('source_key')->count(), 'pages' => Page::whereNotNull('source_key')->count(), 'media' => Media::whereNotNull('source_key')->count(), 'prices' => $priceStats, 'redirects' => Redirect::count(),
                'revisions_original' => Revision::where('kind', 'original')->count(), 'proposals_pending' => Revision::where('kind', 'editorial_proposal')->where('status', 'pending_review')->count()],
            'published_entities' => CatalogItem::where('source_key', 'like', 'wp:%')->where('status', 'published')->count()
                + Page::where('source_key', 'like', 'wp:%')->where('status', 'published')->count() + Category::where('source_key', 'like', 'wp:%')->where('status', 'published')->count(),
            'media_counts' => $mediaCounts,
            'media_bytes' => (int) Media::whereNotNull('source_key')->sum('size'),
            'anomaly_counts' => array_count_values(array_column($anomalies, 'cod')),
            'anomalies_high' => array_values(array_filter($anomalies, fn ($a) => $a['severitate'] === 'high')),
            'price_rows' => $priceRows,
            'currency_counts' => $currencyCount,
            'broken_links' => array_values($broken),
            'forms' => $forms,
            'external_link_hosts' => array_count_values(array_map(fn ($u) => (string) parse_url($u, PHP_URL_HOST), array_keys($externalLinks))),
            'locally_edited' => count(array_filter($textRows, fn ($r) => str_starts_with($r['local_vs_import'], 'EDITAT'))),
            'en_pages' => ['imported' => $pages->where('locale', 'en')->where('state', 'imported')->count(), 'untranslated' => $pages->where('locale', 'en')->filter(fn ($s) => ($s->meta['exception_kind'] ?? '') === 'untranslated')->count(),
                'challenge' => $pages->filter(fn ($s) => ($s->meta['exception_kind'] ?? '') === 'challenge')->count()],
        ];
        if ($write) {
            self::csv('url-map.csv', $urlRows);
            self::csv('media.csv', $mediaRows);
            self::csv('anomalies.csv', $anomalies);
            self::csv('price-diff.csv', $priceRows);
            self::csv('broken-links.csv', array_values($broken));
            self::csv('forms.csv', $forms);
            self::csv('text-diff.csv', $textRows);
            RawArchive::writeJson('reports/reconcile-summary.json', $summary);
            file_put_contents(RawArchive::root().'/reports/reconcile.md', ReportWriter::markdown($summary, $anomalies, $urlRows));
        }

        return $summary + ['_anomalies' => $anomalies, '_url_rows' => $urlRows];
    }

    /** @param array<int,array<string,mixed>> $rows */
    public static function csv(string $name, array $rows): void
    {
        $dir = RawArchive::root().'/reports';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $fh = fopen($dir.'/'.$name, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        if ($rows) {
            fputcsv($fh, array_keys($rows[0]), ',', '"', '\\');
            foreach ($rows as $r) {
                fputcsv($fh, array_map(fn ($v) => is_scalar($v) || $v === null ? $v : json_encode($v, JSON_UNESCAPED_UNICODE), $r), ',', '"', '\\');
            }
        }
        fclose($fh);
    }
}
