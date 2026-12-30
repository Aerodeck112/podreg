<?php

namespace App\View;

/** WCAG 2.2 contrast calculations for the internal style guide (computed, not hand-typed). */
final class Contrast
{
    public const TOKENS = [
        'mist' => '#EBF0ED', 'paper' => '#FFFFFF', 'cream' => '#F4F0E7', 'sage' => '#DCE5DD', 'line' => '#D0D5D1', 'line-strong' => '#727D75',
        'ink' => '#1C1F1B', 'muted' => '#56615A', 'forest' => '#173F2D', 'fir' => '#2D6548', 'night' => '#1C1E1D',
        'lime' => '#AFBB42', 'amber' => '#DFB45F', 'danger' => '#A32A1E', 'on-dark' => '#F4F0E7', 'on-dark-muted' => '#C3CCC5',
    ];

    public static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $c = [];
        foreach ([0, 2, 4] as $i) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            $c[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    public static function ratio(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);

        return round((max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05), 2);
    }

    /** @return array<int,array{fg:string,bg:string,fgHex:string,bgHex:string,ratio:float,aa:bool,aaLarge:bool,use:string}> */
    public static function pairs(): array
    {
        $t = self::TOKENS;
        $pairs = [
            ['ink', 'mist', 'Text de bază pe fundalul paginii'], ['ink', 'paper', 'Text pe carduri'], ['ink', 'cream', 'Text în configurator'], ['ink', 'sage', 'Text pe etichete'],
            ['muted', 'mist', 'Text secundar pe fundal'], ['muted', 'paper', 'Text secundar pe carduri'], ['muted', 'cream', 'Text secundar în configurator'],
            ['forest', 'mist', 'Linkuri și titluri accent'], ['forest', 'paper', 'Linkuri pe carduri'], ['forest', 'sage', 'Etichete stadiu'], ['fir', 'paper', 'Link hover'],
            ['paper', 'forest', 'Buton principal'], ['paper', 'fir', 'Buton principal: hover'], ['on-dark', 'forest', 'Text pe subsol'], ['on-dark-muted', 'forest', 'Text secundar pe subsol'],
            ['lime', 'forest', 'Accent pe fundal închis'], ['lime', 'night', 'Accent pe hero'], ['ink', 'lime', 'Buton accent'], ['ink', 'amber', 'Etichetă „de la”'],
            ['danger', 'paper', 'Mesaje de eroare'], ['danger', 'cream', 'Mesaje de eroare în configurator'],
            ['line-strong', 'paper', 'Bordură câmp (non-text, min 3:1)'], ['line-strong', 'cream', 'Bordură câmp pe crem (non-text)'], ['forest', 'mist', 'Inel de focus (non-text, min 3:1)'],
            ['lime', 'mist', 'NU folosi: lime ca text pe fundal deschis'], ['line', 'paper', 'Doar separatoare decorative'],
        ];
        $out = [];
        foreach ($pairs as [$fg, $bg, $use]) {
            $r = self::ratio($t[$fg], $t[$bg]);
            $out[] = ['fg' => $fg, 'bg' => $bg, 'fgHex' => $t[$fg], 'bgHex' => $t[$bg], 'ratio' => $r, 'aa' => $r >= 4.5, 'aaLarge' => $r >= 3.0, 'use' => $use];
        }

        return $out;
    }
}
