<?php

namespace App\Domain\Offers;

use RuntimeException;

/** O versiune trimisă este imuabilă: modificările se fac numai într-o versiune nouă. */
class OfferLockedException extends RuntimeException
{
    public static function for(string $number, int $version): self
    {
        return new self("Oferta {$number} v{$version} a fost trimisă și nu mai poate fi modificată. Creează o versiune nouă.");
    }
}
