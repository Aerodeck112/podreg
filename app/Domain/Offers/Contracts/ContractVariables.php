<?php

namespace App\Domain\Offers\Contracts;

use App\Domain\Offers\CompanyProfile;
use App\Domain\Offers\OfferDocumentData as D;
use App\Models\Offer;
use App\Support\Money;

/**
 * Whitelist of ${variables} a contract template may use, and their values for an accepted offer.
 * Amounts come from the frozen offer snapshot; tranches are computed exactly (last tranche takes the remainder).
 */
final class ContractVariables
{
    public const ALLOWED = [
        'client_name' => 'Numele clientului', 'client_company' => 'Firma clientului', 'client_tax_id' => 'CUI client', 'client_address' => 'Adresa / localitatea clientului',
        'client_email' => 'E-mail client', 'client_phone' => 'Telefon client',
        'supplier_name' => 'Denumirea furnizorului', 'supplier_tax_id' => 'CUI furnizor', 'supplier_reg_no' => 'Nr. Reg. Com. furnizor', 'supplier_address' => 'Adresa furnizorului',
        'model' => 'Modelul', 'offer_number' => 'Numărul ofertei', 'offer_version' => 'Versiunea ofertei', 'offer_date' => 'Data ofertei',
        'contract_number' => 'Numărul contractului', 'contract_date' => 'Data contractului',
        'currency' => 'Moneda', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'total_net' => 'Total fără TVA', 'vat' => 'TVA', 'total' => 'Total',
        'advance' => 'Avans', 'advance_percent' => 'Procent avans', 'study_fee_deduction' => 'Taxa de studiu dedusă', 'advance_due' => 'Avans de plată după deducere', 'balance' => 'Rest de plată',
        'delivery_term' => 'Termen de livrare', 'delivery_terms' => 'Condiții de livrare', 'payment_terms' => 'Condiții de plată', 'valid_until' => 'Valabilitatea ofertei',
        'tranche_1' => 'Tranșa 1', 'tranche_2' => 'Tranșa 2', 'tranche_3' => 'Tranșa 3', 'tranche_4' => 'Tranșa 4', 'tranches' => 'Toate tranșele (text)',
    ];

    /**
     * @param  array{advance_minor?:?int,delivery_term?:?string,tranches?:array<int,array{label?:string,percent_bp?:int,amount_minor?:int}>,contract_number?:?string,contract_date?:?string,study_fee_deducted_minor?:int}  $input
     * @return array<string,string>
     */
    public static function valuesFor(Offer $offer, array $input = [], ?string $locale = null): array
    {
        $doc = app(D::class)->for($offer);
        $l = $locale ?? $doc['locale'];
        $cur = $doc['currency'];
        $t = $doc['totals'];
        $m = fn (?int $v) => $v === null ? '' : Money::of($v, $cur)->format($l, true);
        $c = $doc['company'] + CompanyProfile::get();
        $total = (int) $t['total_minor'];
        $advance = $input['advance_minor'] ?? null;
        $deducted = (int) ($input['study_fee_deducted_minor'] ?? 0);

        $values = [
            'client_name' => (string) $doc['client']['name'], 'client_company' => (string) $doc['client']['company_name'], 'client_tax_id' => (string) $doc['client']['tax_id'],
            'client_address' => implode(', ', array_filter([$doc['client']['location'], $doc['client']['country']])),
            'client_email' => (string) $doc['client']['email'], 'client_phone' => (string) $doc['client']['phone'],
            'supplier_name' => (string) ($c['legal_name'] ?? $c['name']), 'supplier_tax_id' => (string) $c['tax_id'], 'supplier_reg_no' => (string) $c['reg_no'], 'supplier_address' => (string) $c['address'],
            'model' => (string) $doc['model'], 'offer_number' => (string) $doc['number'], 'offer_version' => (string) $doc['version_no'], 'offer_date' => D::date($doc['date'], $l),
            'contract_number' => (string) ($input['contract_number'] ?? ''), 'contract_date' => D::date($input['contract_date'] ?? now()->timezone(config('podreg.display_timezone'))->toDateString(), $l),
            'currency' => $cur, 'subtotal' => $m($t['subtotal_minor']), 'discount' => $t['discount_minor'] > 0 ? $m($t['discount_minor']) : $m(0),
            'total_net' => $m($t['net_minor'] ?? ($t['vat_mode'] === 'excluded' ? $t['base_minor'] : null)), 'vat' => $m($t['vat_minor']), 'total' => $m($total),
            'advance' => $m($advance), 'advance_percent' => $advance !== null && $total > 0 ? D::vatPercent(intdiv($advance * 10000 + intdiv($total, 2), $total), $l) : '',
            'study_fee_deduction' => $m($deducted), 'advance_due' => $advance !== null ? $m(max(0, $advance - $deducted)) : '',
            'balance' => $advance !== null ? $m($total - $advance) : '',
            'delivery_term' => (string) ($input['delivery_term'] ?? ''), 'delivery_terms' => (string) ($doc['terms']['delivery_terms'] ?? ''), 'payment_terms' => (string) ($doc['terms']['payment_terms'] ?? ''),
            'valid_until' => $doc['valid_until'] ? D::date($doc['valid_until'], $l) : '',
            'tranche_1' => '', 'tranche_2' => '', 'tranche_3' => '', 'tranche_4' => '', 'tranches' => '',
        ];

        $lines = [];
        foreach (self::tranches($total, $cur, (array) ($input['tranches'] ?? [])) as $i => $tr) {
            $text = trim($tr['label'].': '.$m($tr['amount_minor']));
            if ($i < 4) {
                $values['tranche_'.($i + 1)] = $text;
            }
            $lines[] = ($i + 1).'. '.$text;
        }
        $values['tranches'] = implode('; ', $lines);

        return $values;
    }

    /**
     * Exact tranche amounts: percentages are applied to the total with HALF_UP; when percentages sum to 100%
     * the last tranche takes the remainder so the tranches always add up to the total.
     *
     * @return array<int,array{label:string,amount_minor:int}>
     */
    public static function tranches(int $totalMinor, string $currency, array $defs): array
    {
        $out = [];
        $sumBp = 0;
        $sum = 0;
        $defs = array_values(array_filter($defs, fn ($d) => isset($d['percent_bp']) || isset($d['amount_minor'])));
        $allPercent = $defs && count(array_filter($defs, fn ($d) => isset($d['percent_bp']))) === count($defs);
        foreach ($defs as $i => $d) {
            $amount = isset($d['amount_minor']) ? (int) $d['amount_minor'] : Money::of($totalMinor, $currency)->percentBp((int) $d['percent_bp'])->minor;
            $sumBp += (int) ($d['percent_bp'] ?? 0);
            if ($allPercent && $i === count($defs) - 1 && $sumBp === 10000) {
                $amount = $totalMinor - $sum;
            }
            $sum += $amount;
            $out[] = ['label' => (string) ($d['label'] ?? 'Tranșa '.($i + 1)), 'amount_minor' => $amount];
        }

        return $out;
    }
}
