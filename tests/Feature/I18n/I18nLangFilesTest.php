<?php

namespace Tests\Feature\I18n;

use App\Console\Commands\I18n\Audit;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Fișierele de traducere: valide, complete, cu aceleași chei și placeholdere în EN / FR / BG. Fără bază de date. */
class I18nLangFilesTest extends TestCase
{
    private const LOCALES = ['en', 'fr', 'bg'];

    /** Valori care rămân identice în toate limbile (nume proprii, mărci). */
    private const PROPER = ['PODREG', 'Tiny House', 'WhatsApp', 'jud.'];

    public static function locales(): array
    {
        return [['en'], ['fr'], ['bg']];
    }

    private function langJson(string $locale): array
    {
        $raw = file_get_contents(lang_path("{$locale}.json"));
        $data = json_decode($raw, true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), "lang/{$locale}.json nu este JSON valid: ".json_last_error_msg());
        $this->assertIsArray($data);

        return $data;
    }

    /** @return array<string,array<string,mixed>> fișier => chei aplatizate */
    private function phpGroups(string $locale): array
    {
        $out = [];
        foreach (glob(lang_path("{$locale}/*.php")) as $f) {
            $out[basename($f, '.php')] = Arr::dot(require $f);
        }

        return $out;
    }

    public function test_json_files_are_valid_and_share_the_same_keys(): void
    {
        $en = array_keys($this->langJson('en'));
        $this->assertGreaterThan(500, count($en));
        foreach (['fr', 'bg'] as $l) {
            $keys = array_keys($this->langJson($l));
            $this->assertSame([], array_values(array_diff($en, $keys)), "Chei lipsă în lang/{$l}.json");
            $this->assertSame([], array_values(array_diff($keys, $en)), "Chei în plus în lang/{$l}.json");
        }
    }

    #[DataProvider('locales')]
    public function test_json_values_are_filled_and_keep_placeholders(string $locale): void
    {
        foreach ($this->langJson($locale) as $ro => $value) {
            $this->assertIsString($value, "[{$locale}] {$ro}");
            $this->assertNotSame('', trim($value), "[{$locale}] valoare goală: {$ro}");
            $this->assertSame(Audit::placeholders($ro), Audit::placeholders($value), "[{$locale}] placeholdere diferite: {$ro}");
            $this->assertSame(substr_count($ro, '<'), substr_count($value, '<'), "[{$locale}] HTML diferit: {$ro}");
        }
    }

    #[DataProvider('locales')]
    public function test_php_groups_mirror_romanian(string $locale): void
    {
        $ro = $this->phpGroups('ro');
        $this->assertArrayHasKey('validation', $ro);
        $this->assertArrayHasKey('mail', $ro);
        $tr = $this->phpGroups($locale);
        foreach ($ro as $file => $lines) {
            $this->assertArrayHasKey($file, $tr, "Lipsește lang/{$locale}/{$file}.php");
            $this->assertSame([], array_values(array_diff(array_keys($lines), array_keys($tr[$file]))), "Chei lipsă în lang/{$locale}/{$file}.php");
            $this->assertSame([], array_values(array_diff(array_keys($tr[$file]), array_keys($lines))), "Chei în plus în lang/{$locale}/{$file}.php");
            foreach ($lines as $key => $text) {
                if (! is_string($text)) {
                    continue;
                }
                $this->assertIsString($tr[$file][$key], "[{$locale}] {$file}.{$key}");
                $this->assertNotSame('', trim($tr[$file][$key]), "[{$locale}] valoare goală: {$file}.{$key}");
                $this->assertSame(Audit::placeholders($text), Audit::placeholders($tr[$file][$key]), "[{$locale}] placeholdere diferite: {$file}.{$key}");
            }
        }
    }

    public function test_romanian_validation_covers_every_laravel_rule(): void
    {
        $vendor = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $ro = require lang_path('ro/validation.php');
        unset($vendor['custom'], $vendor['attributes']);
        $missing = array_diff(array_keys(Arr::dot($vendor)), array_keys(Arr::dot($ro)));
        $this->assertSame([], array_values($missing), 'Reguli Laravel fără mesaj în lang/ro/validation.php');
        $this->assertSame('Câmpul :attribute este obligatoriu.', $ro['required']);
        foreach (['name', 'email', 'phone', 'locality', 'sqm'] as $attr) {
            $this->assertArrayHasKey($attr, $ro['attributes']);
        }
    }

    public function test_bulgarian_is_written_in_cyrillic(): void
    {
        foreach ($this->langJson('bg') as $ro => $value) {
            if (in_array($value, self::PROPER, true)) {
                continue;
            }
            $this->assertMatchesRegularExpression('/\p{Cyrillic}/u', $value, "[bg] fără chirilice: {$ro}");
        }
        foreach ($this->phpGroups('bg') as $file => $lines) {
            foreach ($lines as $key => $text) {
                if (is_string($text) && preg_match('/\p{L}{3,}/u', $text) && ! preg_match('/^[a-z_]+$/', $text) && ! in_array($text, self::PROPER, true)) {
                    $this->assertMatchesRegularExpression('/\p{Cyrillic}/u', $text, "[bg] fără chirilice: {$file}.{$key}");
                }
            }
        }
    }

    public function test_english_and_french_carry_no_romanian_leftovers(): void
    {
        $names = ['Răstolița', 'Mureș', 'Călimani', 'Poiana Mărului', 'Română'];
        foreach (['en' => '/[ăâîșțĂÂÎȘȚ]/u', 'fr' => '/[ășțĂȘȚ]/u'] as $locale => $rx) {
            foreach ($this->langJson($locale) as $ro => $value) {
                $this->assertDoesNotMatchRegularExpression($rx, str_replace($names, '', $value), "[{$locale}] text românesc rămas: {$ro}");
                if (preg_match('/[ăâîșț]/u', str_replace($names, '', $ro)) && ! in_array($value, self::PROPER, true)) {
                    $this->assertNotSame($ro, $value, "[{$locale}] netradus: {$ro}");
                }
            }
        }
    }

    #[DataProvider('locales')]
    public function test_proper_names_and_toponyms_are_not_translated(string $locale): void
    {
        foreach ($this->langJson($locale) as $ro => $value) {
            foreach (['PODREG', 'EXW', 'Răstolița', 'Tiny House', 'OpenStreetMap'] as $name) {
                if (str_contains($ro, $name)) {
                    $this->assertStringContainsString($name, $value, "[{$locale}] numele „{$name}” trebuie păstrat: {$ro}");
                }
            }
            $this->assertStringNotContainsStringIgnoringCase('Mărului Meadow', $value);
            $this->assertStringNotContainsStringIgnoringCase('Apple Meadow', $value);
        }
    }

    /** Traducerea nu îndulcește condițiile comerciale. */
    public function test_firm_commercial_terms_stay_firm(): void
    {
        $expect = [
            'fără TVA' => ['en' => 'excl. VAT', 'fr' => 'HT', 'bg' => 'без ДДС'],
            'Necesită ofertă' => ['en' => 'Quote required', 'fr' => 'Sur devis', 'bg' => 'По запитване'],
            'Avans' => ['en' => 'Deposit', 'fr' => 'Acompte', 'bg' => 'Авансово плащане'],
        ];
        $contains = [
            'Primești elementele din lemn pregătite, cu predare la Răstolița (EXW). Transportul și montajul pe teren se calculează separat.' => ['en' => 'calculated separately', 'fr' => 'calculés séparément', 'bg' => 'изчисляват отделно'],
            'Deviz orientativ, nu ofertă fermă.' => ['en' => 'not a firm quotation', 'fr' => 'non une offre ferme', 'bg' => 'не твърда оферта'],
            'Kitul nu este costul complet al casei' => ['en' => 'not the full cost', 'fr' => 'n’est pas le coût complet', 'bg' => 'не е пълната цена'],
            'Comandă cu obligație de plată' => ['en' => 'obligation to pay', 'fr' => 'obligation de paiement', 'bg' => 'задължение за плащане'],
        ];
        foreach (self::LOCALES as $l) {
            $json = $this->langJson($l);
            foreach ($expect as $ro => $by) {
                $this->assertSame($by[$l], $json[$ro] ?? null, "[{$l}] {$ro}");
            }
            foreach ($contains as $ro => $by) {
                $this->assertStringContainsString($by[$l], $json[$ro] ?? '', "[{$l}] {$ro}");
            }
            $mail = require lang_path("{$l}/mail.php");
            $this->assertSame($expect['fără TVA'][$l], $mail['common']['vat_excluded']);
            $this->assertStringContainsString($contains[array_key_first($contains)][$l], $mail['common']['kit_scope']);
            $this->assertStringNotContainsString('375', json_encode([$json, $mail])); // tariful generic nu apare în niciun text
        }
    }

    public function test_audit_command_reports_no_missing_public_keys(): void
    {
        $this->artisan('podreg:i18n:audit', ['--fail-on-missing' => true])->assertExitCode(0);

        $report = app(Audit::class)->analyse(self::LOCALES);
        $this->assertSame([], $report['dynamic_unresolved'], 'Apeluri __() dinamice fără sursă declarată în Audit::DYNAMIC');
        $this->assertSame([], $report['group_keys_undefined_in_ro']);
        foreach (self::LOCALES as $l) {
            $this->assertSame([], $report['locales'][$l]['missing_public'], "[{$l}] chei publice lipsă");
            $this->assertSame([], $report['locales'][$l]['missing_groups'], "[{$l}] chei lipsă în fișierele PHP");
            $this->assertSame([], $report['locales'][$l]['placeholder_mismatch']);
            $this->assertSame(100.0, (float) $report['locales'][$l]['coverage_public_pct']);
        }
    }

    public function test_audit_fails_when_a_locale_has_no_translations(): void
    {
        $report = app(Audit::class)->analyse(['xx']); // limbă fără fișiere: toate cheile publice lipsesc
        $this->assertContains('Trimite cererea', $report['locales']['xx']['missing_public']);
        $this->assertContains('mail.common.greeting', $report['locales']['xx']['missing_groups']);

        $this->artisan('podreg:i18n:audit', ['--locale' => ['xx'], '--fail-on-missing' => true])->assertExitCode(1);
    }
}
