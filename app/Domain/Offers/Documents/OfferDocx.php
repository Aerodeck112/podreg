<?php

namespace App\Domain\Offers\Documents;

use App\Domain\Offers\OfferDocumentData as D;
use App\Models\Offer;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

/** Editable DOCX (PhpWord): same content and figures as the PDF, real Word tables and a page-number footer. */
class OfferDocx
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
        $cur = $doc['currency'];
        $tr = fn (string $k, array $r = []) => trans('offers.doc.'.$k, $r, $l);
        $m = fn (?int $v) => D::money($v, $cur, $l);
        $c = $doc['company'];
        $cl = $doc['client'];

        $word = new PhpWord;
        $word->setDefaultFontName('DejaVu Sans');
        $word->setDefaultFontSize(10);
        $word->getDocInfo()->setTitle($doc['title'])->setCreator((string) $c['name']);
        $word->addTitleStyle(1, ['size' => 16, 'bold' => true, 'color' => '173F2D'], ['spaceAfter' => 120]);
        $word->addTitleStyle(2, ['size' => 11, 'bold' => true, 'color' => '173F2D'], ['spaceBefore' => 240, 'spaceAfter' => 100]);
        $word->addTableStyle('lines', ['borderSize' => 4, 'borderColor' => 'C9D3CB', 'cellMargin' => 60], ['bgColor' => '173F2D']);

        $sec = $word->addSection(['marginTop' => 1100, 'marginBottom' => 1000, 'marginLeft' => 900, 'marginRight' => 900]);
        $header = $sec->addHeader();
        $header->addText((string) $c['logo_text'], ['size' => 18, 'bold' => true, 'color' => '173F2D']);
        $header->addText(implode(' · ', array_filter([
            $c['legal_name'] ?? $c['name'],
            $c['tax_id'] ? $tr('tax_id').': '.$c['tax_id'] : null,
            $c['reg_no'] ? $tr('reg_no').': '.$c['reg_no'] : null,
            $c['address'], $c['phone'], $c['email'],
        ])), ['size' => 7.5, 'color' => '55615A']);
        $footer = $sec->addFooter();
        $footer->addPreserveText(
            $doc['number'].' · v'.$doc['version_no'].'    '.$tr('page', ['page' => '{PAGE}', 'pages' => '{NUMPAGES}']),
            ['size' => 8, 'color' => '68746B'], ['alignment' => Jc::END]
        );

        $sec->addTitle($tr($doc['type']), 1);
        $sec->addText($doc['title'], ['color' => '55615A']);
        $sec->addText($tr('number').' '.$doc['number'].' · '.$tr('version').' '.$doc['version_no'].' · '.$tr('date').': '.D::date($doc['date'], $l)
            .($doc['valid_until'] ? ' · '.$tr('valid_until').': '.D::date($doc['valid_until'], $l) : ''), ['bold' => true]);
        $sec->addText($tr('client').': '.implode(', ', array_filter([$cl['company_name'], $cl['name'], $cl['tax_id'] ? $tr('tax_id').' '.$cl['tax_id'] : null, $cl['location'], $cl['phone'], $cl['email']])));
        if ($doc['model']) {
            $sec->addText($tr('model').': '.$doc['model']);
        }
        if ($doc['lead_reference']) {
            $sec->addText($tr('reference').': '.$doc['lead_reference']);
        }
        if ($doc['type'] === 'quick_quote') {
            $sec->addText($tr('orientative'), ['italic' => true, 'color' => '8A6D1F']);
        }

        $this->sections($sec, $doc['sections_before']);

        $sec->addTitle($doc['type'] === 'offer' ? trans('offers.financial_titles.detail', [], $l) : $tr('financial_detail'), 2);
        $table = $sec->addTable('lines');
        $widths = [600, 1100, 4200, 800, 1000, 1500, 1600];
        $table->addRow(null, ['tblHeader' => true]);
        foreach ([$tr('pos'), $tr('code'), $tr('description'), $tr('unit'), $tr('qty'), $tr('unit_price'), $tr('line_total')] as $i => $h) {
            $table->addCell($widths[$i], ['bgColor' => '173F2D'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 8.5], ['alignment' => $i >= 4 ? Jc::END : Jc::START]);
        }
        $multi = count($doc['chapters']) > 1;
        foreach ($doc['chapters'] as $ch) {
            if ($multi || $ch['title']) {
                $table->addRow();
                $table->addCell(array_sum($widths), ['gridSpan' => 7, 'bgColor' => 'E9EFEA'])->addText($ch['title'] ?: $tr('general_chapter'), ['bold' => true, 'color' => '173F2D']);
            }
            foreach ($ch['lines'] as $ln) {
                $style = $ln['counted'] ? ['size' => 9] : ['size' => 9, 'italic' => true, 'color' => '68746B'];
                $desc = $ln['description'].($ln['is_optional'] ? ' ('.($ln['counted'] ? $tr('optional') : $tr('optional_not_included')).')' : '');
                $table->addRow();
                foreach ([(string) $ln['pos'], (string) $ln['code'], $desc, (string) $ln['unit'], D::qtyDisplay($ln['qty'], $l), $m($ln['unit_price_minor']), $m($ln['line_total_minor'])] as $i => $v) {
                    $cell = $table->addCell($widths[$i]);
                    foreach (preg_split('/\R/u', $v) as $part) {
                        $cell->addText($part, $style, ['alignment' => $i >= 4 ? Jc::END : Jc::START]);
                    }
                }
            }
            if ($multi) {
                $table->addRow();
                $table->addCell(array_sum($widths) - $widths[6], ['gridSpan' => 6])->addText($tr('chapter_total'), ['bold' => true, 'size' => 9], ['alignment' => Jc::END]);
                $table->addCell($widths[6])->addText($m($ch['total_minor']), ['bold' => true, 'size' => 9], ['alignment' => Jc::END]);
            }
        }

        $sec->addTitle($doc['type'] === 'offer' ? trans('offers.financial_titles.summary', [], $l) : $tr('summary'), 2);
        $sum = $sec->addTable(['borderSize' => 4, 'borderColor' => 'C9D3CB', 'cellMargin' => 60, 'alignment' => Jc::END]);
        foreach (D::summaryRows($doc) as $row) {
            $grand = $row['key'] === 'total';
            $font = ['bold' => $row['strong'] || $grand, 'size' => $grand ? 11 : 10, 'color' => $grand ? 'FFFFFF' : '1E2C23'];
            $cellStyle = $grand ? ['bgColor' => '173F2D'] : [];
            $sum->addRow();
            $sum->addCell(4200, $cellStyle)->addText($row['label'], $font);
            $sum->addCell(2400, $cellStyle)->addText($m($row['minor']), $font, ['alignment' => Jc::END]);
        }
        $sec->addText(D::vatNote($doc), ['size' => 8.5, 'color' => '55615A'], ['alignment' => Jc::END]);
        if ($doc['type'] === 'technical_study') {
            $sec->addText($tr('study_deduction'), ['italic' => true]);
        }
        foreach (array_filter($doc['terms']) as $k => $v) {
            $run = $sec->addTextRun();
            $run->addText($tr($k).': ', ['bold' => true]);
            $run->addText(preg_replace('/\s*\R\s*/u', ' ', $v));
        }

        $this->sections($sec, $doc['sections_after']);

        if ($doc['annexes']) {
            $sec->addTitle($tr('annexes'), 2);
            foreach ($doc['annexes'] as $a) {
                $sec->addListItem($a);
            }
        }
        if ($doc['notes']) {
            $sec->addTitle($tr('notes'), 2);
            foreach (preg_split('/\R/u', $doc['notes']) as $p) {
                $sec->addText($p);
            }
        }
        $sec->addTextBreak();
        $sec->addText($tr('not_contract'), ['size' => 8.5, 'color' => '55615A']);

        $tmp = tempnam(sys_get_temp_dir(), 'ofdocx');
        IOFactory::createWriter($word, 'Word2007')->save($tmp);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    private function sections($sec, array $sections): void
    {
        foreach ($sections as $s) {
            $sec->addTitle($s['title'], 2);
            foreach (preg_split('/\R/u', (string) $s['body']) as $p) {
                $sec->addText($p, null, ['alignment' => Jc::BOTH]);
            }
        }
    }
}
