<?php

namespace App\Domain\Import\Reports;

/** Rezumat Markdown al reconcilierii (storage/app/import/reports/reconcile.md și secțiunea din docs/MIGRATION.md). */
final class ReportWriter
{
    public const START = '<!-- IMPORT-REPORT:START (generat de `php artisan podreg:import:report --update-docs`; nu edita manual) -->';

    public const END = '<!-- IMPORT-REPORT:END -->';

    public static function markdown(array $s, array $anomalies = [], array $urlRows = [], bool $full = true): string
    {
        $md = [];
        $md[] = '### Rezultatul ultimei reconcilieri ('.substr($s['generated_at'], 0, 16).' UTC)';
        $md[] = '';
        $md[] = '- Domeniu canonic stabilit din răspunsuri reale: **'.($s['canonical'] ?? 'necunoscut').'**';
        $md[] = '- Surse-pagină descoperite: **'.$s['pages_total'].'** (din care '.$s['csv_total'].' în inventarul CSV și '.$s['discovered_outside_csv'].' descoperite suplimentar).';
        $md[] = '- Din inventarul CSV: '.$s['csv_imported'].' / '.$s['csv_total'].' importate.';
        $states = [];
        foreach ($s['pages_by_state'] as $k => $n) {
            $states[] = "$k = $n";
        }
        $md[] = '- Stare pe limbă: '.implode(', ', $states).'.';
        $e = $s['entities'];
        $md[] = '- Entități create/actualizate ('.(($s['published_entities'] ?? 0) > 0 ? "**{$s['published_entities']} publicate „ca pe site” cu --publish-as-is**, restul draft" : 'toate **draft**, nimic publicat de import')."): {$e['categories']} categorii, {$e['catalog_items']} modele de catalog, {$e['pages']} pagini, {$e['media']} fișiere media (".round($s['media_bytes'] / 1048576, 1)." MB), {$e['prices']['total']} prețuri ({$e['prices']['ambigue']} cu ambiguitate, {$e['prices']['publice']} publice, {$e['prices']['aprobate']} aprobate), {$e['redirects']} redirecturi, {$e['revisions_original']} revizii „original”, {$e['proposals_pending']} propuneri editoriale în așteptare.";
        $mc = [];
        foreach ($s['media_counts'] as $k => $n) {
            $mc[] = "$k = $n";
        }
        $md[] = '- Media (surse): '.implode(', ', $mc).'.';
        $md[] = '- Pagini /en/: '.$s['en_pages']['imported'].' importate ca traducere, '.$s['en_pages']['untranslated'].' netraduse (identice cu RO), '.$s['en_pages']['challenge'].' blocate de ecran de verificare.';
        $md[] = '- **Surse nerezolvate (fără destinație și fără excepție): '.count($s['unresolved']).'**';
        foreach (array_slice($s['unresolved'], 0, 30) as $u) {
            $md[] = '  - `'.$u['url'].'` — '.$u['state'].': '.$u['reason'];
        }
        $md[] = '- **Limbi neactivate** (`site.published_locales`, decizia 20): adresele lor nu servesc pagini; răspund **302** către aceeași entitate în română (sau către prima pagină dacă echivalentul nu e publicat). Coloana „URL nou” arată destinația din limba sursei, valabilă din clipa activării limbii; adresele vechi mutate (ex. modele EN de la rădăcină) ajung acolo prin 301.';
        $md[] = '';
        $md[] = '#### Excepții explicite ('.count($s['exceptions']).')';
        $md[] = '';
        $md[] = '| URL vechi | Tip | Motiv |';
        $md[] = '|---|---|---|';
        foreach ($s['exceptions'] as $x) {
            $md[] = '| `'.self::path($x['url']).'` | '.$x['kind'].' | '.self::cell($x['reason']).' |';
        }
        $md[] = '';
        $md[] = '#### Prețuri: semnal CSV față de pagina reală';
        $md[] = '';
        $md[] = '| Pagină | Semnal CSV | În pagină | TVA | Asterisc | Verdict |';
        $md[] = '|---|---|---|---|---|---|';
        foreach ($s['price_rows'] as $r) {
            $md[] = '| `'.self::path($r['url']).'` | '.($r['semnal_csv'] ?: '—').' | '.($r['pret_in_pagina'] ?: '—').' | '.$r['tva'].' | '.$r['asterisc'].' | '.$r['verdict'].' |';
        }
        $md[] = '';
        $md[] = 'Monede întâlnite pe paginile de model: '.implode(', ', array_map(fn ($k, $v) => "$k = $v pagini", array_keys($s['currency_counts']), $s['currency_counts'])).'. Nicio valoare nu a fost convertită sau aprobată automat.';
        $md[] = '';
        $md[] = '#### Anomalii editoriale';
        $md[] = '';
        arsort($s['anomaly_counts']);
        $md[] = implode(', ', array_map(fn ($k, $v) => "`$k` × $v", array_keys($s['anomaly_counts']), $s['anomaly_counts']));
        $md[] = '';
        $md[] = '**Severitate mare:**';
        $md[] = '';
        $seen = [];
        foreach ($s['anomalies_high'] as $a) {
            $line = '- `'.self::path($a['url']).'` — **'.$a['cod'].'**: '.$a['mesaj'].($a['dovada'] ? ' _('.self::cell(mb_substr($a['dovada'], 0, 220)).')_' : '');
            if (! isset($seen[$a['cod'].$a['dovada']])) {
                $md[] = $line;
                $seen[$a['cod'].$a['dovada']] = true;
            }
        }
        $md[] = '';
        $md[] = '#### Linkuri rupte sau către redirecturi ('.count($s['broken_links']).')';
        $md[] = '';
        foreach ($s['broken_links'] as $b) {
            $md[] = '- `'.self::path($b['link']).'` („'.$b['text'].'”, '.$b['zona'].') — '.$b['problema'].'; apare în '.$b['nr_pagini'].' pagini (ex. `'.self::path($b['gasit_in']).'`)';
        }
        $md[] = '';
        $md[] = '#### Formulare găsite ('.count($s['forms']).' apariții) — niciunul trimis';
        $md[] = '';
        $byForm = [];
        foreach ($s['forms'] as $f) {
            $byForm[$f['detalii'].' | '.$f['campuri']][] = self::path($f['url']);
        }
        foreach ($byForm as $k => $urls) {
            $md[] = '- '.$k.' — '.count($urls).' pagini: '.implode(', ', array_map(fn ($u) => "`$u`", array_slice($urls, 0, 8))).(count($urls) > 8 ? ' …' : '');
        }
        $md[] = '';
        $md[] = 'Gazde externe legate din pagini: '.implode(', ', array_map(fn ($k, $v) => "$k ($v)", array_keys($s['external_link_hosts']), $s['external_link_hosts'])).'.';
        if ($full && $urlRows) {
            $md[] = '';
            $md[] = '#### URL vechi → entitate → URL nou';
            $md[] = '';
            $md[] = '| URL vechi | HTTP | Rezolvare | Entitate | URL nou | Traduceri |';
            $md[] = '|---|---|---|---|---|---|';
            foreach ($urlRows as $r) {
                $md[] = '| `'.self::path($r['url_vechi']).'` | '.$r['http_vechi'].' | '.$r['rezolvare'].' | '.$r['entitate'].' | '.($r['url_nou'] ? '`'.$r['url_nou'].'`' : '—').' | '.$r['traduceri'].' |';
            }
        }

        return implode("\n", $md)."\n";
    }

    public static function updateDocs(string $markdown): bool
    {
        $path = base_path('docs/MIGRATION.md');
        if (! is_file($path)) {
            return false;
        }
        $doc = file_get_contents($path);
        $block = self::START."\n\n".$markdown."\n".self::END;
        if (str_contains($doc, self::START) && str_contains($doc, self::END)) {
            $doc = preg_replace('/'.preg_quote(self::START, '/').'.*?'.preg_quote(self::END, '/').'/s', str_replace(['\\', '$'], ['\\\\', '\\$'], $block), $doc);
        } else {
            $doc = rtrim($doc)."\n\n".$block."\n";
        }

        return file_put_contents($path, $doc) !== false;
    }

    private static function path(string $url): string
    {
        $p = parse_url($url);

        return ($p['path'] ?? $url).(isset($p['query']) ? '?'.$p['query'] : '');
    }

    private static function cell(?string $s): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], (string) $s);
    }
}
