<?php

namespace App\Domain\Chat\Safety;

/** Maschează e-mailul și telefonul: înainte de apelul la furnizorul extern, la salvarea întrebărilor fără răspuns și în panou. */
final class PiiMasker
{
    public const EMAIL = '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u';

    public const PHONE = '/(?<![\p{L}\p{N}])(?:\+|00)?\d(?:[\s().\/-]{0,3}\d){8,14}(?![\p{L}\p{N}])/u';

    public static function mask(string $text): string
    {
        $text = preg_replace(self::EMAIL, '[e-mail]', $text) ?? $text;

        return preg_replace(self::PHONE, '[telefon]', $text) ?? $text;
    }

    /** Pentru panou: maschează și numele/localitatea reținute în conversație. */
    public static function maskKnown(string $text, array $known): string
    {
        $text = self::mask($text);
        foreach ($known as $label => $value) {
            if (is_string($value) && mb_strlen($value) >= 3) {
                $text = str_ireplace($value, '['.$label.']', $text);
            }
        }

        return $text;
    }
}
