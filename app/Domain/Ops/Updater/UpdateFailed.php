<?php

namespace App\Domain\Ops\Updater;

use RuntimeException;

class UpdateFailed extends RuntimeException
{
    public function __construct(string $message, public readonly string $status = 'failed', public readonly ?array $journal = null)
    {
        parent::__construct($message);
    }
}
