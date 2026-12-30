<?php

namespace App\Domain\Cms;

/** Small word-level diff (LCS) for the "before / after" comparison of revisions. Output is escaped HTML. */
final class TextDiff
{
    private const MAX_TOKENS = 600;

    public static function html(string $before, string $after): string
    {
        $a = self::tokens($before);
        $b = self::tokens($after);
        if (count($a) > self::MAX_TOKENS || count($b) > self::MAX_TOKENS) {
            return ($before !== '' ? '<del>'.e(self::plain($before)).'</del> ' : '').($after !== '' ? '<ins>'.e(self::plain($after)).'</ins>' : '');
        }
        $n = count($a);
        $m = count($b);
        $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
            }
        }
        $out = [];
        $push = function (string $op, string $token) use (&$out) {
            $last = count($out) - 1;
            if ($last >= 0 && $out[$last][0] === $op) {
                $out[$last][1] .= ' '.$token;
            } else {
                $out[] = [$op, $token];
            }
        };
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $push('=', $a[$i]);
                $i++;
                $j++;
            } elseif ($l[$i + 1][$j] >= $l[$i][$j + 1]) {
                $push('-', $a[$i++]);
            } else {
                $push('+', $b[$j++]);
            }
        }
        while ($i < $n) {
            $push('-', $a[$i++]);
        }
        while ($j < $m) {
            $push('+', $b[$j++]);
        }

        return implode(' ', array_map(fn ($p) => match ($p[0]) {
            '-' => '<del>'.e($p[1]).'</del>',
            '+' => '<ins>'.e($p[1]).'</ins>',
            default => e($p[1]),
        }, $out));
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>'], ' ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /** @return list<string> */
    private static function tokens(string $text): array
    {
        $plain = self::plain($text);

        return $plain === '' ? [] : explode(' ', $plain);
    }
}
