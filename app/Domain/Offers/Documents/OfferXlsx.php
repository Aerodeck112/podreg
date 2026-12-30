<?php

namespace App\Domain\Offers\Documents;

use App\Domain\Offers\OfferDocumentData as D;
use App\Models\Offer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * XLSX with VERIFIABLE totals: every line value is a formula (qty × unit price, rounded), the subtotal is a
 * SUM over the counted lines, VAT/total are formulas, and a "control" block compares the formula result with
 * the total stored in the CRM (difference must be 0). Named ranges: OFFER_SUBTOTAL, OFFER_TOTAL, OFFER_CONTROL_DIFF.
 */
class OfferXlsx
{
    public function __construct(private D $data) {}

    public function render(Offer $offer): string
    {
        return $this->renderDocument($this->data->for($offer));
    }

    /** @param array<string,mixed> $doc */
    public function renderDocument(array $doc): string
    {
        $l = $doc['locale'];
        $t = $doc['totals'];
        $tr = fn (string $k, array $r = []) => trans('offers.doc.'.$k, $r, $l);
        $num = '#,##0.00';
        $dec = fn (?int $minor) => $minor === null ? null : $minor / 100; // display only; formulas recompute from cells

        $book = new Spreadsheet;
        $book->getProperties()->setTitle($doc['title'])->setCreator((string) $doc['company']['name']);
        $book->getDefaultStyle()->getFont()->setName('DejaVu Sans')->setSize(10);
        $s = $book->getActiveSheet();
        $s->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '-', $doc['number']), 0, 31));

        $s->setCellValue('A1', (string) $doc['company']['logo_text']);
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('173F2D');
        $s->setCellValue('A2', $tr($doc['type']).' — '.$doc['title']);
        $s->getStyle('A2')->getFont()->setBold(true)->setSize(12);
        $s->setCellValue('A3', $tr('number').' '.$doc['number'].' · '.$tr('version').' '.$doc['version_no'].' · '.$tr('date').': '.D::date($doc['date'], $l)
            .($doc['valid_until'] ? ' · '.$tr('valid_until').': '.D::date($doc['valid_until'], $l) : ''));
        $s->setCellValue('A4', $tr('client').': '.implode(', ', array_filter([$doc['client']['company_name'], $doc['client']['name'], $doc['client']['location']])));
        $s->setCellValue('A5', D::vatNote($doc).' · '.$doc['currency']);

        $row = 7;
        foreach (['A' => $tr('pos'), 'B' => $tr('code'), 'C' => $tr('description'), 'D' => $tr('unit'), 'E' => $tr('qty'), 'F' => $tr('unit_price'), 'G' => $tr('line_total')] as $col => $h) {
            $s->setCellValue($col.$row, $h);
        }
        $s->getStyle("A{$row}:G{$row}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $s->getStyle("A{$row}:G{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('173F2D');
        $s->freezePane('A'.($row + 1));

        $counted = [];
        $multi = count($doc['chapters']) > 1;
        foreach ($doc['chapters'] as $ch) {
            if ($multi || $ch['title']) {
                $row++;
                $s->setCellValue("A{$row}", $ch['title'] ?: $tr('general_chapter'));
                $s->mergeCells("A{$row}:G{$row}");
                $s->getStyle("A{$row}")->getFont()->setBold(true);
                $s->getStyle("A{$row}:G{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E9EFEA');
            }
            foreach ($ch['lines'] as $ln) {
                $row++;
                $s->setCellValue("A{$row}", $ln['pos']);
                $s->setCellValueExplicit("B{$row}", (string) $ln['code'], DataType::TYPE_STRING);
                $s->setCellValue("C{$row}", $ln['description'].($ln['is_optional'] ? ' ('.($ln['counted'] ? $tr('optional') : $tr('optional_not_included')).')' : ''));
                $s->setCellValue("D{$row}", (string) $ln['unit']);
                $s->setCellValue("E{$row}", (float) $ln['qty']);
                $s->setCellValue("F{$row}", $dec($ln['unit_price_minor']));
                $s->setCellValue("G{$row}", "=ROUND(E{$row}*F{$row},2)");
                $s->getStyle("E{$row}")->getNumberFormat()->setFormatCode('#,##0.###');
                $s->getStyle("F{$row}:G{$row}")->getNumberFormat()->setFormatCode($num);
                if ($ln['counted']) {
                    $counted[] = "G{$row}";
                } else {
                    $s->getStyle("A{$row}:G{$row}")->getFont()->setItalic(true)->getColor()->setRGB('68746B');
                }
            }
        }
        $s->getStyle("C8:C{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        // totals — all formulas
        $row += 2;
        $put = function (string $label, string $formula, bool $bold = false) use ($s, &$row, $num): string {
            $s->setCellValue("F{$row}", $label);
            $s->setCellValue("G{$row}", $formula);
            $s->getStyle("G{$row}")->getNumberFormat()->setFormatCode($num);
            $s->getStyle("F{$row}:G{$row}")->getFont()->setBold($bold);
            $s->getStyle("F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            return 'G'.$row++;
        };
        $subtotal = $put($tr('subtotal'), $counted ? '=SUM('.implode(',', $this->ranges($counted)).')' : '=0', true);
        $base = "{$subtotal}";
        if ($t['discount_minor'] > 0) {
            $discount = $doc['discount_bp']
                ? $put($tr('discount').' '.D::vatPercent($doc['discount_bp'], $l), "=ROUND({$subtotal}*".($doc['discount_bp'] / 10000).',2)')
                : $put($tr('discount'), '='.$dec($t['discount_minor']));
            $base .= "-{$discount}";
        }
        if ($t['transport_minor'] > 0) {
            $base .= '+'.$put($tr('transport'), '='.$dec($t['transport_minor']));
        }
        if ($t['assembly_minor'] > 0) {
            $base .= '+'.$put($tr('assembly'), '='.$dec($t['assembly_minor']));
        }
        $rate = $t['vat_rate_bp'] !== null ? $t['vat_rate_bp'] / 10000 : null;
        if ($t['vat_mode'] === 'excluded' && $rate !== null) {
            $net = $put($tr('net'), "={$base}", true);
            $vat = $put($tr('vat').' '.D::vatPercent($t['vat_rate_bp'], $l), "=ROUND({$net}*{$rate},2)");
            $total = $put($tr('gross'), "={$net}+{$vat}", true);
        } elseif ($t['vat_mode'] === 'included') {
            $total = $put($tr('gross'), "={$base}", true);
            if ($rate !== null) {
                $put($tr('of_which_vat').' '.D::vatPercent($t['vat_rate_bp'], $l), "={$total}-ROUND({$total}/(1+{$rate}),2)");
            }
        } else {
            $total = $put($t['vat_mode'] === 'excluded' ? $tr('net') : $tr('total'), "={$base}", true);
        }
        $s->getStyle($total)->getFont()->setSize(12);

        // control block
        $row++;
        $s->setCellValue("E{$row}", $tr('control'));
        $s->getStyle("E{$row}")->getFont()->setBold(true);
        $row++;
        $stored = $put($tr('stored_total'), '='.$dec($t['total_minor']));
        $diff = $put($tr('difference'), "=ROUND({$total}-{$stored},2)", true);
        $s->setCellValue("C{$row}", $tr('control_ok'));
        $s->getStyle("C{$row}")->getFont()->setItalic(true)->getColor()->setRGB('68746B');

        $title = $s->getTitle();
        foreach (['OFFER_SUBTOTAL' => $subtotal, 'OFFER_TOTAL' => $total, 'OFFER_STORED_TOTAL' => $stored, 'OFFER_CONTROL_DIFF' => $diff] as $name => $cell) {
            $book->addNamedRange(new NamedRange($name, $s, '$'.$cell[0].'$'.substr($cell, 1)));
        }

        foreach (['A' => 6, 'B' => 14, 'C' => 60, 'D' => 9, 'E' => 12, 'F' => 26, 'G' => 18] as $col => $w) {
            $s->getColumnDimension($col)->setWidth($w);
        }
        $s->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $s->getHeaderFooter()->setOddFooter('&L'.$doc['number'].' v'.$doc['version_no'].'&R'.$tr('page', ['page' => '&P', 'pages' => '&N']));

        $tmp = tempnam(sys_get_temp_dir(), 'ofxlsx');
        $writer = new Xlsx($book);
        $writer->setPreCalculateFormulas(true);
        $writer->save($tmp);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        $book->disconnectWorksheets();

        return $bytes;
    }

    /** Collapse consecutive cells (G8,G9,G10) into ranges (G8:G10) for a readable SUM. */
    private function ranges(array $cells): array
    {
        $out = [];
        $start = $prev = null;
        foreach ($cells as $c) {
            $n = (int) substr($c, 1);
            if ($start === null) {
                $start = $prev = $n;
            } elseif ($n === $prev + 1) {
                $prev = $n;
            } else {
                $out[] = $start === $prev ? "G{$start}" : "G{$start}:G{$prev}";
                $start = $prev = $n;
            }
        }
        if ($start !== null) {
            $out[] = $start === $prev ? "G{$start}" : "G{$start}:G{$prev}";
        }

        return $out;
    }
}
