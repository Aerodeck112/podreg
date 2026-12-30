<?php

namespace App\Domain\Ops\PackageVerifier;

use RuntimeException;

/** Pachet respins la verificare. `reason` este un cod stabil (folosit în teste și în jurnal). */
class PackageRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
