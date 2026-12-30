<?php

namespace App\Domain\Ops\Installer;

use RuntimeException;

class InstallerException extends RuntimeException
{
    /** @param array<string, string> $errors erori pe câmpuri */
    public function __construct(string $message, public readonly string $reason = 'error', public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
