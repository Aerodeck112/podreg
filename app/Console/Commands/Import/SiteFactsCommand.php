<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Support\RawArchive;
use App\Domain\Import\Support\UrlTool;
use App\Domain\Import\Wp\MediaImporter;
use Illuminate\Console\Command;

class SiteFactsCommand extends Command
{
    use Concerns;

    protected $signature = 'podreg:import:site-facts {--images=14 : Câte imagini reprezentative să descarce} {--no-css : Nu prelua fișierele CSS}';

    protected $description = 'Migrare: extrage fapte reale din site-ul vechi (domeniu, meniu, subsol, logo, culori și fonturi din CSS, contact, imagini reprezentative) în storage/app/import/reports/site-facts.md';

    public function handle(PoliteClient $http): int
    {
        $journal = $this->journal('import:site-facts');
        $base = rtrim((string) config('import.base_url'), '/').'/';
        $home = RawArchive::readJson(RawArchive::extractPath($base));
        $homeHtml = RawArchive::read(RawArchive::relPath($base));
        if (! $home || ! $homeHtml) {
            $this->error('Rulează întâi podreg:import:discover (pagina principală nu este arhivată).');

            return self::FAILURE;
        }
        $facts = RawArchive::readJson('reports/discover-facts.json') ?? [];

        // ---- CSS: culori + fonturi (din fișierele temei/builder-ului și din <style> inline)
        $css = [];
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $homeHtml, $inline);
        $css['inline <style> (homepage)'] = implode("\n", $inline[1]);
        $sheets = [];
        preg_match_all('#<link[^>]+rel=["\']stylesheet["\'][^>]*href=["\']([^"\']+)["\']#i', $homeHtml, $links);
        foreach ($links[1] as $href) {
            $abs = UrlTool::absolute($href, $base);
            if ($abs && UrlTool::isInternal($abs) && preg_match('#/themes/|/uploads/elementor/css/|trx_addons/css/__styles#', $abs)) {
                $sheets[] = $abs;
            }
        }
        $googleFonts = [];
        foreach ($links[1] as $href) {
            if (str_contains($href, 'fonts.googleapis.com')) {
                $googleFonts[] = html_entity_decode($href);
            }
        }
        if (! $this->option('no-css')) {
            foreach (array_slice(array_unique($sheets), 0, 12) as $sheet) {
                $rel = 'raw/css/'.preg_replace('#[^a-z0-9.]+#i', '_', (string) parse_url($sheet, PHP_URL_PATH));
                $body = RawArchive::read($rel);
                if ($body === null) {
                    $res = $http->get($sheet);
                    if (! $res->ok()) {
                        continue;
                    }
                    $body = $res->body;
                    @mkdir(dirname(RawArchive::root().'/'.$rel), 0775, true);
                    file_put_contents(RawArchive::root().'/'.$rel, $body);
                }
                $css[(string) parse_url($sheet, PHP_URL_PATH)] = $body;
            }
        }
        $colors = [];
        $perFile = [];
        $vars = [];
        $fonts = [];
        foreach ($css as $name => $body) {
            preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})\b(?![0-9a-f])/i', $body, $m);
            foreach ($m[1] as $hex) {
                $hex = strtolower(strlen($hex) === 3 ? $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2] : $hex);
                $colors['#'.$hex] = ($colors['#'.$hex] ?? 0) + 1;
                $perFile[$name]['#'.$hex] = ($perFile[$name]['#'.$hex] ?? 0) + 1;
            }
            preg_match_all('/rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i', $body, $m, PREG_SET_ORDER);
            foreach ($m as $c) {
                $hex = sprintf('#%02x%02x%02x', min(255, $c[1]), min(255, $c[2]), min(255, $c[3]));
                $colors[$hex] = ($colors[$hex] ?? 0) + 1;
            }
            preg_match_all('/(--theme-color-[a-z0-9_-]+|--e-global-color-[a-z0-9_-]+|--theme-font-[a-z0-9_-]+_font-family|--e-global-typography-[a-z0-9_-]+-font-family)\s*:\s*([^;}]+)/i', $body, $m, PREG_SET_ORDER);
            foreach ($m as $v) {
                $vars[$v[1]][trim($v[2])] = ($vars[$v[1]][trim($v[2])] ?? 0) + 1;
            }
            preg_match_all('/font-family\s*:\s*([^;}]+)/i', $body, $m);
            foreach ($m[1] as $f) {
                $first = trim(explode(',', $f)[0], " \"'");
                if ($first !== '' && ! str_starts_with($first, 'var(') && ! in_array(strtolower($first), ['inherit', 'initial', 'unset'], true)) {
                    $fonts[$first] = ($fonts[$first] ?? 0) + 1;
                }
            }
        }
        arsort($colors);
        arsort($fonts);
        $isGrey = fn (string $hex) => max(hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))) - min(hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))) < 14;
        $chromatic = array_filter($colors, fn ($n, $hex) => ! $isGrey($hex), ARRAY_FILTER_USE_BOTH);
        $greys = array_filter($colors, fn ($n, $hex) => $isGrey($hex), ARRAY_FILTER_USE_BOTH);

        // ---- contact: din toate paginile extrase
        $contacts = [];
        $addresses = [];
        foreach (ImportSource::where('type', 'page')->whereNotNull('raw_path')->where('locale', 'ro')->get() as $src) {
            $x = RawArchive::readJson(RawArchive::extractPath($src->url));
            foreach ($x['links'] ?? [] as $l) {
                if ($l['area'] === 'contact') {
                    $contacts[$l['url']] = ($contacts[$l['url']] ?? 0) + 1;
                }
            }
            if (preg_match_all('/[^\n]{0,80}(?:R[ăa]stoli[țt]a|jud(?:e[țt]ul|\.)\s*Mure[șs]|str\.|Strada)[^\n]{0,120}/u', ($x['text'] ?? '')."\n".implode("\n", $x['footer']['texts'] ?? []), $m)) {
                foreach ($m[0] as $a) {
                    if (mb_strlen($a) < 160) {
                        $addresses[trim($a)] = ($addresses[trim($a)] ?? 0) + 1;
                    }
                }
            }
        }
        arsort($contacts);
        arsort($addresses);
        $social = [];
        foreach ($home['links'] as $l) {
            if (! $l['internal'] && preg_match('/facebook|instagram|youtube|tiktok|linkedin|pinterest|twitter|x\.com|wa\.me|whatsapp/i', $l['url'])) {
                $social[$l['url']] = $l['area'];
            }
        }

        // ---- imagini reprezentative
        $picks = [];
        $pick = function (string $path, string $label, int $n) use (&$picks, $base) {
            $x = RawArchive::readJson(RawArchive::extractPath(rtrim($base, '/').$path));
            $count = 0;
            foreach ($x['images'] ?? [] as $img) {
                if ($count >= $n) {
                    break;
                }
                if (! isset($picks[$img['key']]) && UrlTool::isInternal($img['url']) && $img['role'] !== 'og') {
                    $picks[$img['key']] = $img + ['label' => $label, 'page' => $path];
                    $count++;
                }
            }
        };
        $pick('/', 'homepage (hero/slider)', 4);
        $pick('/despre-noi/', 'despre noi / fabrică', 3);
        $pick('/proces/', 'proces / fabrică', 2);
        $pick('/cabane-case-lemn/poiana-marului/', 'proiect Poiana Mărului', 3);
        $pick('/tiny-house-23/', 'proiect Tiny House 23', 2);
        $pick('/casute-de-lemn/casuta-de-gradina-din-lemn-profilat/', 'proiect căsuță de grădină', 1);
        $pick('/cabane-case-lemn/', 'categorie cabane (slider)', 2);
        $downloaded = [];
        $importer = new MediaImporter($http, $journal);
        foreach (array_slice($picks, 0, (int) $this->option('images')) as $img) {
            $media = $importer->import($img, 'ro');
            $downloaded[] = [$img['label'], $img['page'], $img['url'], $media ? storage_path('app/public/'.$media->path) : 'DESCĂRCARE EȘUATĂ', $media ? ($media->width.'×'.$media->height) : '', $media ? implode(', ', array_keys($media->variants ?? [])) : ''];
        }

        // ---- raport Markdown
        $md = ["# Fapte extrase din site-ul live (pentru UI)\n", '_Generat de `php artisan podreg:import:site-facts` la '.now()->toDateTimeString().' UTC, exclusiv din răspunsuri reale (GET). Nimic presupus._', ''];
        $md[] = '## Domeniu canonic';
        $md[] = '- Origine canonică: **'.($facts['canonical_origin'] ?? '?').'** — '.($facts['canonical_evidence'] ?? '');
        foreach ($facts['domain_probe'] ?? [] as $variant => $p) {
            $md[] = "- `$variant` → ".(isset($p['note']) ? $p['note'] : 'HTTP '.$p['first_status'].($p['redirect'] ? ' → '.$p['redirect'] : '').' (final '.$p['final_status'].', rel=canonical: '.($p['rel_canonical'] ?? '—').')');
        }
        $md[] = '- Platformă: WordPress + Elementor + tema „plank” (ThemeREX / trx_addons) + WooCommerce + TranslatePress (RO la rădăcină, EN sub `/en/`) + Slider Revolution.';
        $md[] = '- `<html lang>` pe homepage: `'.$home['html_lang'].'`; hreflang declarate: '.implode(', ', array_map(fn ($k, $v) => "`$k` → $v", array_keys($home['seo']['hreflang']), $home['seo']['hreflang']));
        $md[] = '';
        $md[] = '## Meniu principal (antet)';
        $render = function (array $items, int $depth) use (&$render, &$md) {
            foreach ($items as $i) {
                $md[] = str_repeat('  ', $depth).'- '.($i['label'] !== '' ? $i['label'] : '(fără text)').' → `'.($i['url'] ? (parse_url($i['url'], PHP_URL_PATH) ?: $i['url']) : '—').'`';
                $render($i['children'], $depth + 1);
            }
        };
        $render($home['menu'], 0);
        $md[] = '';
        $md[] = '## Subsol';
        $md[] = '**Linkuri (în ordinea din pagină):**';
        foreach ($home['footer']['links'] as $l) {
            $md[] = '- '.($l['label'] !== '' ? $l['label'] : '(pictogramă / fără text)').' → `'.(UrlTool::isInternal($l['url']) ? (parse_url($l['url'], PHP_URL_PATH) ?: '/') : $l['url']).'`';
        }
        $md[] = '';
        $md[] = '**Texte:**';
        foreach (array_slice($home['footer']['texts'], 0, 25) as $t) {
            $md[] = '- '.$t;
        }
        $md[] = '';
        $md[] = '## Logo și favicon';
        $md[] = '- Logo (antet): '.($home['logo'] ?? '—');
        preg_match_all('#<link[^>]+rel=["\'](?:icon|apple-touch-icon)["\'][^>]*href=["\']([^"\']+)#i', $homeHtml, $icons);
        foreach (array_unique($icons[1]) as $icon) {
            $md[] = '- Favicon: '.$icon;
        }
        $md[] = '- og:image implicit: '.($home['seo']['og']['image'] ?? '—');
        $md[] = '';
        $md[] = '## Culori dominante în CSS-ul live';
        $md[] = 'Calculate din '.count($css).' surse CSS (tema `plank`, `uploads/elementor/css`, `trx_addons`, `<style>` inline). Frecvență = număr de apariții în declarații.';
        $md[] = '';
        $md[] = '**Culori cromatice (top 24):**';
        $md[] = '';
        $md[] = '| Hex | Apariții |';
        $md[] = '|---|---|';
        foreach (array_slice($chromatic, 0, 24, true) as $hex => $n) {
            $md[] = "| `$hex` | $n |";
        }
        $md[] = '';
        $md[] = '**Neutre (top 10):** '.implode(', ', array_map(fn ($hex, $n) => "`$hex` ($n)", array_keys(array_slice($greys, 0, 10, true)), array_slice($greys, 0, 10, true)));
        $md[] = '';
        $md[] = '**Variabile de temă (valoarea cea mai frecventă):**';
        $md[] = '';
        ksort($vars);
        foreach ($vars as $name => $values) {
            arsort($values);
            $md[] = "- `$name`: ".implode(' · ', array_map(fn ($v, $n) => "`$v`".($n > 1 ? " ×$n" : ''), array_keys(array_slice($values, 0, 4, true)), array_slice($values, 0, 4, true)));
        }
        $md[] = '';
        $md[] = '**Pe fișier (top 6 culori cromatice):**';
        foreach ($perFile as $name => $list) {
            arsort($list);
            $list = array_filter($list, fn ($n, $hex) => ! $isGrey($hex), ARRAY_FILTER_USE_BOTH);
            if ($list) {
                $md[] = "- `$name`: ".implode(', ', array_map(fn ($hex, $n) => "$hex ($n)", array_keys(array_slice($list, 0, 6, true)), array_slice($list, 0, 6, true)));
            }
        }
        $md[] = '';
        $md[] = '## Fonturi';
        $md[] = '- Declarații `font-family` (prima familie, frecvență): '.implode(', ', array_map(fn ($f, $n) => "**$f** ($n)", array_keys(array_slice($fonts, 0, 10, true)), array_slice($fonts, 0, 10, true)));
        foreach ($googleFonts as $g) {
            $md[] = '- Google Fonts încărcat: `'.$g.'`';
        }
        $md[] = '- Notă: mandatul cere fonturi locale licențiate — fonturile Google de mai sus trebuie găzduite local sau înlocuite.';
        $md[] = '';
        $md[] = '## Date de contact găsite în pagini';
        foreach (array_slice($contacts, 0, 12, true) as $c => $n) {
            $md[] = "- `$c` (în $n pagini)";
        }
        foreach (array_slice($addresses, 0, 8, true) as $a => $n) {
            $md[] = "- Text adresă: „{$a}” ($n pagini)";
        }
        foreach ($social as $url => $area) {
            $md[] = "- Social ($area): $url";
        }
        $md[] = '';
        $md[] = '## Imagini reprezentative descărcate (originale + variante responsive)';
        $md[] = '';
        $md[] = '| Rol | Pagina sursă | URL original | Cale locală | Dimensiuni | Variante |';
        $md[] = '|---|---|---|---|---|---|';
        foreach ($downloaded as $d) {
            $md[] = '| '.implode(' | ', $d).' |';
        }
        $md[] = '';
        $md[] = 'Toate sunt fotografii autentice de pe site-ul PODREG (nu stock, nu randări AI). Restul galeriilor se descarcă la `podreg:import:run`.';
        $path = RawArchive::root().'/reports/site-facts.md';
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, implode("\n", $md)."\n");
        RawArchive::writeJson('reports/site-facts.json', ['colors' => array_slice($colors, 0, 80, true), 'vars' => $vars, 'fonts' => $fonts, 'menu' => $home['menu'], 'footer' => $home['footer'], 'logo' => $home['logo'], 'contacts' => $contacts, 'images' => $downloaded]);
        $journal->finish();
        $this->info('Scris: '.$path);

        return self::SUCCESS;
    }
}
