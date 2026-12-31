<?php

namespace App\Console\Commands\I18n;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Finder\Finder;

/**
 * Auditul traducerilor: chei folosite în cod vs. chei existente în lang/, pe limbă.
 * Interfața de administrare (Filament) rămâne în română și nu intră în verificarea de chei lipsă.
 * Detalii și reguli: docs/TRADUCERI.md.
 */
class Audit extends Command
{
    protected $signature = 'podreg:i18n:audit
        {--locale=* : Limbile verificate (implicit: toate în afară de ro)}
        {--fail-on-missing : Cod de ieșire 1 dacă lipsesc chei în zona publică (pentru CI)}
        {--hardcoded : Listează toate șirurile vizibile suspecte, nu doar primele}
        {--json : Raport JSON pe stdout}';

    protected $description = 'Verifică traducerile EN/FR/BG: chei lipsă sau în plus, placeholdere, șiruri vizibile hardcodate.';

    /** Directoare scanate (relative la rădăcina aplicației). */
    public const SCAN = ['app', 'resources/views', 'resources/js'];

    /** Zona de administrare: rămâne în română. */
    public const ADMIN_PATHS = [
        'app/Filament/', '/Filament/', 'resources/views/filament/', 'resources/views/shop/filament/', 'resources/views/ops/',
        'app/Console/', // comenzi rulate de administrator
        '_internal.blade.php', 'internal_notification.blade.php', 'bank_account_changed.blade.php', // e-mailuri către echipă
    ];

    /**
     * Texte care ajung în __() printr-o variabilă (etichete din constante și enumerări). Fără această listă ar lipsi din audit.
     * 'consts'  => Clasă::CONSTANTĂ (valorile șirului sunt chei), 'enums' => enumerări cu label() afișate public,
     * 'wrappers' => funcții locale care primesc textul și îl trec prin __().
     */
    public const DYNAMIC = [
        'consts' => [
            'app/Http/Requests/Shop/DeliveryCheckRequest.php' => ['COUNTRIES'],
            'app/Domain/Shop/DeliveryResolver.php' => ['ACCESS', 'GROUND', 'REASONS'],
            'app/Models/Shop/Order.php' => ['FINANCIAL', 'FULFILLMENT'],
        ],
        'enums' => ['app/Enums/ConstructionType.php', 'app/Enums/DeliveryStage.php', 'app/Enums/ProjectStage.php'],
        'wrappers' => ['$tooMany'],
    ];

    private const CALL = '(?<![\w>$:])(?:__|trans|trans_choice|@lang|@choice|Lang::get|Lang::choice)\(\s*';

    private const STR = '(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")';

    public function handle(): int
    {
        $locales = $this->option('locale') ?: array_values(array_diff(array_keys(config('podreg.locales')), ['ro']));
        $report = $this->analyse($locales);

        if ($this->option('json')) {
            $this->output->writeln(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        } else {
            $this->render($report);
        }

        $missing = array_sum(array_map(fn ($l) => count($l['missing_public']) + count($l['missing_groups']) + count($l['placeholder_mismatch']) + count($l['empty']), $report['locales']));

        return $this->option('fail-on-missing') && $missing > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string,mixed> */
    public function analyse(array $locales): array
    {
        $used = $this->usedKeys();
        $groupsRo = $this->groups('ro');

        $json = [];   // text keys (cheia = textul RO)
        $group = [];  // chei pe fișier: mail.common.greeting
        foreach ($used['keys'] as $key => $info) {
            $isGroup = (bool) preg_match('/^[a-z][a-z0-9_-]*\.[A-Za-z0-9_.-]+$/', $key) && isset($groupsRo[strtok($key, '.')]);
            $isGroup ? $group[$key] = $info : $json[$key] = $info;
        }
        $publicJson = array_filter($json, fn ($i) => $i['public']);

        $out = [
            'summary' => [
                'files_scanned' => $used['files'],
                'calls' => $used['calls'],
                'text_keys' => count($json),
                'text_keys_public' => count($publicJson),
                'text_keys_admin_only' => count($json) - count($publicJson),
                'group_keys_used' => count($group),
                'group_files_ro' => array_map(fn ($g) => count(Arr::dot($g)), $groupsRo),
            ],
            'dynamic_unresolved' => $used['dynamic'],
            'group_keys_undefined_in_ro' => array_values(array_filter(array_keys($group), fn ($k) => ! Arr::has($groupsRo[strtok($k, '.')], substr($k, strlen(strtok($k, '.')) + 1)))),
            'hardcoded' => $this->hardcoded(),
            'locales' => [],
        ];

        foreach ($locales as $locale) {
            $file = lang_path("{$locale}.json");
            $map = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
            $groups = $this->groups($locale);

            $missingGroups = [];
            $mismatch = [];
            $empty = [];
            foreach ($groupsRo as $name => $ro) {
                $roFlat = Arr::dot($ro);
                $flat = Arr::dot($groups[$name] ?? []);
                foreach ($roFlat as $k => $v) {
                    if (! array_key_exists($k, $flat)) {
                        $missingGroups[] = "{$name}.{$k}";
                    } elseif (is_string($v) && is_string($flat[$k])) {
                        if (trim($flat[$k]) === '' && trim($v) !== '') {
                            $empty[] = "{$name}.{$k}";
                        }
                        if (self::placeholders($v) !== self::placeholders($flat[$k])) {
                            $mismatch[] = "{$name}.{$k}";
                        }
                    }
                }
            }
            foreach ($map as $k => $v) {
                if (! is_string($v) || trim($v) === '') {
                    $empty[] = $k;
                } elseif (self::placeholders($k) !== self::placeholders($v)) {
                    $mismatch[] = $k;
                }
            }

            $out['locales'][$locale] = [
                'json_keys' => count($map),
                'public_keys' => count($publicJson),
                'public_translated' => count(array_intersect_key($publicJson, $map)),
                'coverage_public_pct' => count($publicJson) ? round(100 * count(array_intersect_key($publicJson, $map)) / count($publicJson), 1) : 100.0,
                'missing_public' => array_values(array_diff(array_keys($publicJson), array_keys($map))),
                'untranslated_admin' => count(array_diff(array_keys($json), array_keys($publicJson), array_keys($map))),
                'extra' => array_values(array_diff(array_keys($map), array_keys($json))),
                'group_keys' => array_sum(array_map(fn ($g) => count(Arr::dot($g)), $groups)),
                'missing_groups' => $missingGroups,
                'placeholder_mismatch' => $mismatch,
                'empty' => $empty,
                'same_as_ro' => array_values(array_filter(array_keys(array_intersect_key($map, $publicJson)), fn ($k) => $map[$k] === $k && preg_match('/[ăâîșț]|\s/u', $k))),
            ];
        }

        return $out;
    }

    /**
     * @return array{keys:array<string,array{public:bool,files:string[]}>,dynamic:string[],files:int,calls:int}
     */
    public function usedKeys(): array
    {
        $keys = [];
        $dynamic = [];
        $calls = 0;
        $add = function (string $key, string $rel) use (&$keys) {
            if ($key === '' || preg_match('/\{\w+\}/', $key)) {
                return; // exemple din comentarii: __("mail.{type}.subject")
            }
            $keys[$key] ??= ['public' => false, 'files' => []];
            $keys[$key]['public'] = $keys[$key]['public'] || ! self::isAdmin($rel);
            if (! in_array($rel, $keys[$key]['files'], true) && count($keys[$key]['files']) < 5) {
                $keys[$key]['files'][] = $rel;
            }
        };

        $finder = Finder::create()->files()->in(array_filter(array_map('base_path', self::SCAN), 'is_dir'))->name(['*.php', '*.js']);
        $n = 0;
        foreach ($finder as $file) {
            $n++;
            $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
            $src = $file->getContents();
            if ($file->getExtension() === 'js' || str_starts_with($rel, 'app/Console/Commands/I18n/')) {
                continue; // JS primește textele prin data-* din Blade; literalele RO de rezervă apar la „hardcoded”
            }

            // 1) apeluri cu literal
            preg_match_all('/'.self::CALL.self::STR.'\s*(\.(?!\.)|,|\)|\?)/su', $src, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($m as $hit) {
                $calls++;
                $raw = ($hit[1][0] ?? '') !== '' ? self::unquote($hit[1][0], "'") : self::unquote($hit[2][0] ?? '', '"');
                if ($hit[3][0] === '.') {
                    if (preg_match('/^([a-z][a-z0-9_-]*)\./', $raw, $g) && is_file(lang_path("ro/{$g[1]}.php"))) {
                        continue; // prefix de grup (ex. 'offers.doc.'.$k): acoperit de paritatea fișierelor lang/<limbă>/*.php
                    }
                    $dynamic[] = $rel.':'.self::lineNo($src, $hit[0][1]).' '.trim(substr($src, $hit[0][1], 70));

                    continue;
                }
                $add($raw, $rel);
            }

            // 2) apeluri cu expresie: ternar cu două literale, tablou literal, variabilă locală cu tablou în același fișier
            preg_match_all('/'.self::CALL.'(?![\'"])([^;\n]{0,400})/u', $src, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($m as $hit) {
                $calls++;
                $expr = $hit[1][0];
                $resolved = false;
                if (preg_match('/^\[(.*?)\]\s*\[/su', $expr, $a) || preg_match('/^[^,()]*\?\s*(.*?)\)/su', $expr.')', $a)) {
                    foreach (self::strings($a[1]) as $s) {
                        if (! preg_match('/^[a-z_]+$/', $s)) {
                            $add($s, $rel);
                            $resolved = true;
                        }
                    }
                }
                if (! $resolved && preg_match('/^\$(\w+)\s*[\[)]/', $expr, $v)) {
                    foreach ($this->localArrayValues($src, $v[1]) as $s) {
                        $add($s, $rel);
                        $resolved = true;
                    }
                }
                $known = (bool) preg_match('/->label\(\)|::[A-Z_]+\[|^\$(label|message|subjectKey)\b/', $expr);
                if (! $resolved && ! $known) {
                    $dynamic[] = $rel.':'.self::lineNo($src, $hit[0][1]).' '.trim(substr($src, $hit[0][1], 70));
                }
            }

            // 3) funcții locale care trec argumentul prin __()
            foreach (self::DYNAMIC['wrappers'] as $w) {
                preg_match_all('/'.preg_quote($w, '/').'\(\s*'.self::STR.'\s*\)/su', $src, $m, PREG_SET_ORDER);
                foreach ($m as $hit) {
                    $add(($hit[1] ?? '') !== '' ? self::unquote($hit[1], "'") : self::unquote($hit[2] ?? '', '"'), $rel);
                }
            }

            // 4) tablouri locale iterate în Blade: @foreach($countries as $code => $label) … __($label)
            if (str_contains($src, '__($label)') && preg_match_all('/@foreach\(\s*\$(\w+)\s+as\s+\$\w+\s*=>\s*\$label\)/', $src, $m)) {
                foreach ($m[1] as $var) {
                    foreach ($this->localArrayValues($src, $var) as $s) {
                        $add($s, $rel);
                    }
                }
            }
        }

        // 5) constante și enumerări declarate
        foreach (self::DYNAMIC['consts'] as $rel => $consts) {
            $src = is_file(base_path($rel)) ? (string) file_get_contents(base_path($rel)) : '';
            foreach ($consts as $const) {
                if (preg_match('/const\s+'.$const.'\s*=\s*\[(.*?)\];/su', $src, $a)) {
                    foreach (self::arrayValues($a[1]) as $s) {
                        $add($s, $rel);
                    }
                } else {
                    $dynamic[] = "{$rel}: constanta {$const} nu a fost găsită";
                }
            }
        }
        foreach (self::DYNAMIC['enums'] as $rel) {
            $src = is_file(base_path($rel)) ? (string) file_get_contents(base_path($rel)) : '';
            if (preg_match('/function\s+label\(\)[^{]*\{(.*?)\n    \}/su', $src, $a)) {
                foreach (self::arrayValues($a[1]) as $s) {
                    $add($s, $rel);
                }
            } else {
                $dynamic[] = "{$rel}: label() nu a fost găsit";
            }
        }

        ksort($keys);

        return ['keys' => $keys, 'dynamic' => array_values(array_unique($dynamic)), 'files' => $n, 'calls' => $calls];
    }

    /**
     * Șiruri vizibile suspecte: text în șabloanele publice care nu trece prin __()/trans() și literale românești în JS.
     *
     * @return string[] "fișier:linie text"
     */
    public function hardcoded(): array
    {
        $out = [];
        $dirs = array_filter([resource_path('views'), resource_path('js')], 'is_dir');
        foreach (Finder::create()->files()->in($dirs)->name(['*.blade.php', '*.js'])->sortByName() as $file) {
            $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
            if (self::isAdmin($rel) || str_contains($rel, 'styleguide') || str_ends_with($rel, 'welcome.blade.php')) {
                continue;
            }
            $src = $file->getContents();

            if ($file->getExtension() === 'js') {
                preg_match_all('/([\'"`])((?:(?!\1).)*[ăâîșțĂÂÎȘȚ](?:(?!\1).)*)\1/u', $src, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
                foreach ($m as $hit) {
                    $lineText = self::lineText($src, $hit[0][1]);
                    if (preg_match('#^\s*(//|\*|/\*)#', $lineText)) {
                        continue;
                    }
                    $fallback = (bool) preg_match('/\|\|\s*$|,\s*$/', substr($src, max(0, $hit[0][1] - 12), 12));
                    $out[] = $rel.':'.self::lineNo($src, $hit[0][1]).' ['.($fallback ? 'text de rezervă JS' : 'literal JS').'] '.mb_strimwidth($hit[2][0], 0, 80, '…');
                }

                continue;
            }

            $blank = fn (array $m) => preg_replace('/[^\n]/u', ' ', $m[0]);
            $clean = $src;
            foreach ([
                '/\{\{--.*?--\}\}/su', '/<!--.*?-->/su', '/@php\b.*?@endphp/su', '/<\?php.*?\?>/su', '/<script\b.*?<\/script>/siu', '/<style\b.*?<\/style>/siu',
                '/\{\{.*?\}\}/su', '/\{!!.*?!!\}/su',
            ] as $rx) {
                $clean = preg_replace_callback($rx, $blank, $clean);
            }
            // directive cu paranteze (echilibrate pe 3 niveluri): @if(...), @foreach(...), @selected(...)
            $clean = preg_replace_callback('/@[a-zA-Z]+\s*\((?:[^()]|\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))*\)/su', $blank, $clean);
            $clean = preg_replace_callback('/@[a-zA-Z]+\b/u', $blank, $clean);

            // atribute vizibile
            preg_match_all('/(?<![:\w-])(alt|title|placeholder|aria-label|aria-description|label|content)\s*=\s*"([^"]*\p{L}{3,}[^"]*)"/u', $clean, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($m as $hit) {
                if ($hit[1][0] === 'content' && ! preg_match('/[ăâîșț]|\s\p{L}{3,}\s/u', $hit[2][0])) {
                    continue; // meta tehnice (viewport, charset…)
                }
                if (self::looksLikeText($hit[2][0])) {
                    $out[] = $rel.':'.self::lineNo($clean, $hit[0][1]).' [atribut '.$hit[1][0].'] '.mb_strimwidth(trim($hit[2][0]), 0, 80, '…');
                }
            }
            // noduri text
            $noTags = preg_replace_callback('/<[^<>]*>/su', $blank, $clean);
            preg_match_all('/[^\s][^\n]*/u', $noTags, $m, PREG_OFFSET_CAPTURE);
            foreach ($m[0] as $hit) {
                $text = trim(preg_replace('/\s+/u', ' ', $hit[0]));
                if (self::looksLikeText($text)) {
                    $out[] = $rel.':'.self::lineNo($noTags, $hit[1]).' [text] '.mb_strimwidth($text, 0, 80, '…');
                }
            }
        }

        return $out;
    }

    private static function looksLikeText(string $s): bool
    {
        $s = trim(html_entity_decode($s));
        if (! preg_match('/\p{L}{3,}/u', $s)) {
            return false;
        }
        // nume proprii, unități, simboluri, fragmente de cod rămase
        $bare = trim(preg_replace('/\b(PODREG|EXW|EUR|RON|TVA|CUI|IBAN|SWIFT|BIC|PDF|DOCX|XLSX|VITIM|Tiny House|WhatsApp|Facebook|Instagram|YouTube|Google|Răstolița|Mureș)\b|m²|[\d\W_]+/u', ' ', $s));

        return (bool) preg_match('/\p{L}{3,}/u', $bare) && ! preg_match('/^[\w.-]+$|[=$;{}]|->|::/u', $s);
    }

    /** @return array<string,array> grupurile PHP ale unei limbi: nume fișier => tablou */
    private function groups(string $locale): array
    {
        $out = [];
        foreach (glob(lang_path("{$locale}/*.php")) ?: [] as $f) {
            $data = require $f;
            if (is_array($data)) {
                $out[basename($f, '.php')] = $data;
            }
        }
        ksort($out);

        return $out;
    }

    /** @return string[] valorile-șir ale unui tablou local `$var = [ ... ];` */
    private function localArrayValues(string $src, string $var): array
    {
        return preg_match('/\$'.preg_quote($var, '/').'\s*=\s*\[(.*?)\];/su', $src, $a) ? self::arrayValues($a[1]) : [];
    }

    /** @return string[] valorile (nu cheile) dintr-un corp de tablou sau de match */
    private static function arrayValues(string $body): array
    {
        preg_match_all('/=>\s*'.self::STR.'/su', $body, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $hit) {
            $out[] = ($hit[1] ?? '') !== '' ? self::unquote($hit[1], "'") : self::unquote($hit[2] ?? '', '"');
        }

        return array_values(array_filter($out, fn ($s) => $s !== ''));
    }

    /** @return string[] */
    private static function strings(string $body): array
    {
        preg_match_all('/'.self::STR.'/su', $body, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $hit) {
            $out[] = ($hit[1] ?? '') !== '' ? self::unquote($hit[1], "'") : self::unquote($hit[2] ?? '', '"');
        }

        return array_values(array_filter($out, fn ($s) => $s !== ''));
    }

    private static function unquote(string $s, string $q): string
    {
        return $q === "'" ? strtr($s, ["\\'" => "'", '\\\\' => '\\']) : stripcslashes($s);
    }

    /** @return string[] placeholderele :nume, sortate */
    public static function placeholders(string $s): array
    {
        preg_match_all('/(?<![\w:]):[a-zA-Z_][a-zA-Z0-9_]*/u', $s, $m);
        $p = array_map('strtolower', $m[0]);
        sort($p);

        return $p;
    }

    public static function isAdmin(string $rel): bool
    {
        foreach (self::ADMIN_PATHS as $p) {
            if (str_contains($rel, $p)) {
                return true;
            }
        }

        return false;
    }

    private static function lineNo(string $src, int $offset): int
    {
        return substr_count($src, "\n", 0, $offset) + 1;
    }

    private static function lineText(string $src, int $offset): string
    {
        $start = strrpos(substr($src, 0, $offset), "\n");

        return substr($src, $start === false ? 0 : $start + 1, 200);
    }

    private function render(array $r): void
    {
        $s = $r['summary'];
        $this->info("Fișiere scanate: {$s['files_scanned']} · apeluri: {$s['calls']} · chei text: {$s['text_keys']} (publice: {$s['text_keys_public']}, doar administrare: {$s['text_keys_admin_only']}) · chei pe fișier folosite: {$s['group_keys_used']}");
        $this->line('Fișiere lang/ro: '.collect($s['group_files_ro'])->map(fn ($n, $g) => "{$g}.php ({$n})")->implode(', '));

        $rows = [];
        foreach ($r['locales'] as $l => $d) {
            $rows[] = [$l, $d['json_keys'], "{$d['public_translated']}/{$d['public_keys']}", $d['coverage_public_pct'].' %', count($d['missing_public']), count($d['missing_groups']), count($d['extra']), count($d['placeholder_mismatch']), count($d['empty']), $d['untranslated_admin']];
        }
        $this->table(['Limbă', 'Chei JSON', 'Publice traduse', 'Acoperire', 'Lipsă (public)', 'Lipsă (fișiere)', 'În plus', 'Placeholdere ≠', 'Goale', 'Admin netradus (ok)'], $rows);

        foreach ($r['locales'] as $l => $d) {
            foreach (['missing_public' => 'chei publice lipsă', 'missing_groups' => 'chei lipsă în lang/'.$l.'/*.php', 'placeholder_mismatch' => 'placeholdere diferite', 'empty' => 'valori goale', 'extra' => 'chei nefolosite în cod'] as $k => $label) {
                if ($d[$k]) {
                    $this->warn("[{$l}] {$label}: ".count($d[$k]));
                    foreach (array_slice($d[$k], 0, $this->output->isVerbose() ? null : 15) as $key) {
                        $this->line('   - '.mb_strimwidth($key, 0, 140, '…'));
                    }
                }
            }
        }
        if ($r['group_keys_undefined_in_ro']) {
            $this->warn('Chei pe fișier folosite în cod dar nedefinite în lang/ro: '.implode(', ', $r['group_keys_undefined_in_ro']));
        }
        if ($r['dynamic_unresolved']) {
            $this->warn('Apeluri dinamice nerezolvate (verifică manual, adaugă sursa în Audit::DYNAMIC): '.count($r['dynamic_unresolved']));
            foreach ($r['dynamic_unresolved'] as $d) {
                $this->line('   - '.$d);
            }
        }
        $h = $r['hardcoded'];
        $this->line('');
        $this->warn('Șiruri vizibile suspecte (fără __()): '.count($h).($this->option('hardcoded') || ! $h ? '' : ' — primele 20; toate cu --hardcoded'));
        foreach ($this->option('hardcoded') ? $h : array_slice($h, 0, 20) as $line) {
            $this->line('   - '.$line);
        }
    }
}
