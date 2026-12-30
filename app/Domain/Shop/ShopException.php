<?php

namespace App\Domain\Shop;

use RuntimeException;

/** Refuz de business cu mesaj pentru utilizator și cod stabil pentru teste/loguri. */
class ShopException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly array $context = [])
    {
        parent::__construct($message);
    }
}
