<?php

namespace App\Domain\Offers\Import;

use App\Domain\Offers\OfferBuilder;
use App\Domain\Offers\OfferTotals;
use App\Models\Lead;
use App\Models\Offer;
use App\Support\Money;
use App\Support\Reference;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Import of an existing estimate from XLSX/CSV with column mapping and total verification.
 * Rule: differences are REPORTED (per line and for the grand total), never silently corrected.
 * The imported offer is a draft that keeps the list of differences in meta.import.
 */
class OfferImporter
{
    public const FIELDS = ['chapter' => 'Capitol', 'code' => 'Cod', 'description' => 'Descriere', 'unit' => 'UM', 'qty' => 'Cantitate', 'unit_price' => 'Preț unitar', 'line_total' => 'Valoare linie (pentru verificare)'];

    private const HINTS = [
        'chapter' => '/^(capitol|categorie|chapter|sec[tț]iune)/iu',
        'code' => '/^(cod|code|sku|articol nr)/iu',
        'description' => '/(descriere|denumire|description|articol|produs|lucrare)/iu',
        'unit' => '/^(u\.?m\.?|unit|unitate)/iu',
        'qty' => '/(cant|qty|quantity|buc[aă][tț]i)/iu',
        'unit_price' => '/(pre[tț]\s*unit|unit\s*price|pre[tț]\/|p\.?u\.?$|^pre[tț]$|^price$)/iu',
        'line_total' => '/(valoare|total|amount|sum[aă])/iu',
    ];

    public function __construct(private OfferBuilder $builder, private OfferTotals $totals) {}

    /** @return array{headers:string[],rows:array<int,array<int,mixed>>} first non-empty row = headers */
    public function read(string $path, ?string $extension = null): array
    {
        $ext = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $reader = IOFactory::createReader($ext === 'csv' ? 'Csv' : 'Xlsx');
        if ($ext === 'csv') {
            $head = (string) file_get_contents($path, false, null, 0, 4096);
            $reader->setDelimiter(substr_count($head, ';') >= substr_count($head, ',') ? ';' : ',');
            $reader->setInputEncoding('UTF-8');
            // keep the text exactly as written: "44,875" must stay a string, not become a guessed number
            $reader->setValueBinder(new StringValueBinder);
        } else {
            $reader->setReadDataOnly(true);
        }
        $sheet = $reader->load($path)->getActiveSheet();
        $raw = $sheet->toArray(null, true, false, false);
        $rows = array_values(array_filter($raw, fn ($r) => count(array_filter($r, fn ($c) => $c !== null && trim((string) $c) !== '')) > 0));
        $headers = array_map(fn ($h) => trim((string) $h), array_shift($rows) ?? []);

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** @return array<string,?int> field => column index */
    public function suggestMapping(array $headers): array
    {
        $map = array_fill_keys(array_keys(self::FIELDS), null);
        foreach (['chapter', 'code', 'unit', 'qty', 'unit_price', 'description', 'line_total'] as $field) {
            foreach ($headers as $i => $h) {
                if (! in_array($i, $map, true) && preg_match(self::HINTS[$field], (string) $h)) {
                    $map[$field] = $i;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Exact decimal from a cell. Returns null for empty, and the string "ambiguous" when a text value such as
     * "44,875" or "56.960" cannot be told apart (thousands vs decimals) — a human must decide.
     */
    public static function decimal(mixed $v): ?string
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return rtrim(rtrim(sprintf('%.4F', $v), '0'), '.') ?: '0';
        }
        $s = preg_replace('/[^\d,.\-]/u', '', str_replace(["\u{00A0}", "\u{202F}", ' '], '', (string) $v));
        if ($s === '' || ! preg_match('/\d/', $s)) {
            return null;
        }
        $hasDot = str_contains($s, '.');
        $hasComma = str_contains($s, ',');
        if ($hasDot && $hasComma) {
            $decimalSep = strrpos($s, ',') > strrpos($s, '.') ? ',' : '.';
            $s = str_replace($decimalSep === ',' ? '.' : ',', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($hasDot || $hasComma) {
            $sep = $hasDot ? '.' : ',';
            if (substr_count($s, $sep) > 1) {
                $s = str_replace($sep, '', $s); // 1.234.567 → thousands
            } elseif (preg_match('/^-?\d{1,3}'.preg_quote($sep, '/').'\d{3}$/', $s)) {
                return 'ambiguous';
            } else {
                $s = str_replace(',', '.', $s);
            }
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $s) ? $s : null;
    }

    /**
     * @param  array<string,?int>  $mapping
     * @return array{lines:array<int,array<string,mixed>>,issues:array<int,array{row:int,type:string,message:string}>,computed_total_minor:int,declared_total_minor:?int,total_matches:?bool,currency:string}
     */
    public function analyze(array $rows, array $mapping, string $currency = 'EUR', ?string $declaredTotal = null): array
    {
        $currency = strtoupper($currency);
        $lines = [];
        $issues = [];
        $sum = 0;
        $cell = fn (array $r, string $f) => ($mapping[$f] ?? null) !== null ? ($r[$mapping[$f]] ?? null) : null;

        foreach ($rows as $i => $r) {
            $rowNo = $i + 2; // header is row 1
            $desc = trim((string) $cell($r, 'description'));
            $qty = self::decimal($cell($r, 'qty'));
            $price = self::decimal($cell($r, 'unit_price'));
            $given = self::decimal($cell($r, 'line_total'));
            if ($desc === '' && $price === null && $qty === null) {
                continue;
            }
            if ($desc !== '' && $price === null && $qty === null) {
                if (preg_match('/^(total|subtotal|tva|vat)\b/iu', $desc)) {
                    continue; // summary rows of the source file are not lines
                }
            }
            $flags = [];
            foreach (['qty' => $qty, 'unit_price' => $price, 'line_total' => $given] as $f => $val) {
                if ($val === 'ambiguous') {
                    $flags[] = $f;
                    $issues[] = ['row' => $rowNo, 'type' => 'ambiguous_number', 'message' => 'Valoare ambiguă în „'.self::FIELDS[$f].'”: „'.trim((string) $cell($r, $f)).'” (separator de mii sau zecimal?). Nu a fost interpretată; completeaz-o manual.'];
                }
            }
            $qtyOk = $qty !== null && $qty !== 'ambiguous';
            $priceOk = $price !== null && $price !== 'ambiguous';
            if ($desc === '') {
                $issues[] = ['row' => $rowNo, 'type' => 'missing_description', 'message' => 'Linie fără descriere.'];
            }
            if (! $priceOk && ! in_array('unit_price', $flags, true)) {
                $issues[] = ['row' => $rowNo, 'type' => 'missing_price', 'message' => 'Linie fără preț unitar: importată cu 0, de completat.'];
            }
            $qtyStr = $qtyOk ? OfferTotals::qty($qty) : '1.000';
            if (! $qtyOk && ! in_array('qty', $flags, true)) {
                $issues[] = ['row' => $rowNo, 'type' => 'missing_qty', 'message' => 'Linie fără cantitate: s-a folosit 1.'];
            }
            $priceMinor = $priceOk ? Money::fromDecimal($price, $currency)->minor : 0;
            $lineMinor = OfferTotals::lineTotalMinor($qtyStr, $priceMinor, $currency);
            if ($given !== null && $given !== 'ambiguous') {
                $givenMinor = Money::fromDecimal($given, $currency)->minor;
                if ($givenMinor !== $lineMinor) {
                    $issues[] = ['row' => $rowNo, 'type' => 'line_total_mismatch', 'message' => 'Valoarea liniei din fișier ('.Money::of($givenMinor, $currency)->format('ro', true).') diferă de cantitate × preț ('.Money::of($lineMinor, $currency)->format('ro', true).'). Nu a fost corectată automat.'];
                }
            }
            $sum += $lineMinor;
            $lines[] = [
                'row' => $rowNo, 'chapter' => trim((string) $cell($r, 'chapter')) ?: null, 'code' => trim((string) $cell($r, 'code')) ?: null,
                'description' => $desc !== '' ? $desc : '(fără descriere)', 'unit' => trim((string) $cell($r, 'unit')) ?: null,
                'qty' => $qtyStr, 'unit_price_minor' => $priceMinor, 'line_total_minor' => $lineMinor, 'needs_validation' => (bool) $flags,
            ];
        }

        $declared = self::decimal($declaredTotal);
        $declaredMinor = $declared !== null && $declared !== 'ambiguous' ? Money::fromDecimal($declared, $currency)->minor : null;
        if ($declared === 'ambiguous') {
            $issues[] = ['row' => 0, 'type' => 'ambiguous_number', 'message' => "Totalul declarat „{$declaredTotal}” este ambiguu și nu a fost folosit la verificare."];
        }
        if ($declaredMinor !== null && $declaredMinor !== $sum) {
            $issues[] = ['row' => 0, 'type' => 'total_mismatch', 'message' => 'Totalul declarat ('.Money::of($declaredMinor, $currency)->format('ro', true).') diferă de suma liniilor importate ('.Money::of($sum, $currency)->format('ro', true).'): diferență '.Money::of($declaredMinor - $sum, $currency)->format('ro', true).'. Verifică fișierul sursă.'];
        }

        return ['lines' => $lines, 'issues' => $issues, 'computed_total_minor' => $sum, 'declared_total_minor' => $declaredMinor, 'total_matches' => $declaredMinor === null ? null : $declaredMinor === $sum, 'currency' => $currency];
    }

    /** Creates a DRAFT offer from an analysis. Issues travel with the offer (meta.import) and into the lead timeline. */
    public function import(Lead $lead, array $analysis, array $options = [], ?int $userId = null): Offer
    {
        if (! $analysis['lines']) {
            throw new \InvalidArgumentException('Fișierul nu conține nicio linie de importat.');
        }

        return DB::transaction(function () use ($lead, $analysis, $options, $userId) {
            $locale = $options['locale'] ?? $lead->locale ?? 'ro';
            $needsValidation = (bool) ($options['needs_validation'] ?? false) || collect($analysis['lines'])->contains('needs_validation', true);
            $offer = Offer::create([
                'lead_id' => $lead->id, 'number' => Reference::next('offer', 'OF'), 'version_no' => 1, 'type' => 'offer', 'status' => 'draft',
                'title' => $options['title'] ?? trans('offers.default_title', ['subject' => $lead->item ? $lead->item->t('title', $locale) : $lead->name], $locale),
                'catalog_item_id' => $lead->catalog_item_id, 'currency' => $analysis['currency'],
                'vat_mode' => $options['vat_mode'] ?? Settings::get('offers.default_vat_mode', 'unknown'), 'vat_rate_bp' => $options['vat_rate_bp'] ?? Settings::get('offers.default_vat_rate_bp'),
                'locale' => $locale, 'valid_until' => now()->addDays((int) Settings::get('crm.offer_valid_days', 30))->toDateString(),
                'meta' => ['financial_after' => 3, 'import' => [
                    'source' => $options['source'] ?? null, 'issues' => $analysis['issues'], 'declared_total_minor' => $analysis['declared_total_minor'],
                    'computed_total_minor' => $analysis['computed_total_minor'], 'total_matches' => $analysis['total_matches'], 'needs_validation' => $needsValidation,
                ]],
                'created_by' => $userId ?? auth()->id(),
            ]);
            foreach (array_values((array) trans('offers.default_sections', [], $locale)) as $i => $s) {
                $offer->sections()->create(['position' => $i + 1, 'title' => $s['title'], 'body' => $s['body']]);
            }
            foreach ($analysis['lines'] as $i => $l) {
                $offer->items()->create($this->builder->lineAttributes($l, $i + 1));
            }
            $this->totals->recalculate($offer);
            $n = count($analysis['issues']);
            $lead->log('offer.imported', "Deviz importat ca ofertă {$offer->number} (".count($analysis['lines']).' linii)'.($n ? " — {$n} diferențe/semnalări de verificat, necorectate automat" : ', totaluri verificate').($needsValidation ? '; liniile sunt marcate „de validat”' : '').'.', ['offer_id' => $offer->id, 'issues' => $n], $userId);

            return $offer->fresh(['items', 'sections']);
        });
    }

    /** Human confirmed the imported lines: the offer may be sent. */
    public function markValidated(Offer $offer, ?int $userId = null): Offer
    {
        $meta = $offer->meta ?? [];
        if (! empty($meta['import']['needs_validation'])) {
            $meta['import']['needs_validation'] = false;
            $meta['import']['validated_by'] = $userId ?? auth()->id();
            $meta['import']['validated_at'] = now()->toIso8601String();
            $offer->forceFill(['meta' => $meta])->save();
            $offer->lead?->log('offer.import_validated', "Liniile importate ale ofertei {$offer->number} au fost validate de om.", ['offer_id' => $offer->id], $userId);
        }

        return $offer;
    }
}
