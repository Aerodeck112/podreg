<?php

namespace App\Domain\Offers\Documents;

use App\Domain\Offers\CompanyProfile;
use App\Domain\Offers\OfferDocumentData;
use App\Models\Offer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Professional A4 PDF via dompdf. DejaVu Sans (bundled with dompdf) covers Romanian and French
 * diacritics and Bulgarian Cyrillic. Footer: "Pagina X din Y" in the offer's language.
 */
class OfferPdf
{
    public function __construct(private OfferDocumentData $data) {}

    public function render(Offer $offer): string
    {
        return $this->renderDocument($this->data->for($offer));
    }

    /** @param array<string,mixed> $doc */
    public function renderDocument(array $doc): string
    {
        $locale = $doc['locale'];
        $html = view('pdf.offer', [
            'doc' => $doc,
            'l' => $locale,
            'logo' => CompanyProfile::logoDataUri($doc['company']['logo_path'] ?? null),
        ])->render();

        $cache = storage_path('app/dompdf');
        File::ensureDirectoryExists($cache);
        $options = new Options;
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setChroot([$cache]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $label = trans('offers.doc.page', ['page' => '{PAGE_NUM}', 'pages' => '{PAGE_COUNT}'], $locale);
        $canvas->page_text($canvas->get_width() - 150, $canvas->get_height() - 34, $label, $font, 8, [0.41, 0.45, 0.42]);
        $canvas->page_text(42, $canvas->get_height() - 34, $doc['number'].' · v'.$doc['version_no'], $font, 8, [0.41, 0.45, 0.42]);
        $pdf->addInfo('Title', $doc['title']);
        $pdf->addInfo('Author', (string) $doc['company']['name']);

        return (string) $pdf->output();
    }

    public static function filename(array|Offer $doc, string $ext = 'pdf'): string
    {
        $number = is_array($doc) ? $doc['number'] : $doc->number;
        $version = is_array($doc) ? $doc['version_no'] : $doc->version_no;

        return preg_replace('/[^A-Za-z0-9._-]+/', '-', "PODREG-{$number}-v{$version}").'.'.$ext;
    }
}
