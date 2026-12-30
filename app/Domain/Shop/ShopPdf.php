<?php

namespace App\Domain\Shop;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** PDF A4 prin dompdf (DejaVu Sans: diacritice RO/FR și chirilice BG). Fără resurse externe. */
class ShopPdf
{
    public function render(string $view, array $data, string $title): string
    {
        $cache = storage_path('app/dompdf');
        File::ensureDirectoryExists($cache);
        $o = new Options;
        $o->setDefaultFont('DejaVu Sans');
        $o->setIsRemoteEnabled(false);
        $o->setIsPhpEnabled(false);
        $o->setIsHtml5ParserEnabled(true);
        $o->setFontCache($cache);
        $o->setTempDir($cache);
        $o->setChroot([$cache]);

        $pdf = new Dompdf($o);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        $pdf->addInfo('Title', $title);
        $pdf->addInfo('Author', 'PODREG');

        return (string) $pdf->output();
    }
}
