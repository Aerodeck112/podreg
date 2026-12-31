<?php

namespace App\Domain\Chat\Providers;

class ProviderException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $tokensIn = 0, public readonly int $tokensOut = 0)
    {
        parent::__construct($message);
    }
}
