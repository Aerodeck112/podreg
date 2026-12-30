<?php

namespace App\Domain\Ops\Installer;

/** Puntea installerului către aplicația Laravel (pornită abia după ce .env există). */
interface AppRunner
{
    /** Rulează o comandă artisan; aruncă excepție la eșec. @return string output */
    public function artisan(string $command, array $parameters = []): string;

    public function countUsers(): int;

    /** Creează primul administrator (rol superadmin). */
    public function createAdmin(string $name, string $email, string $password): void;

    public function sendTestMail(string $to): void;

    /** Ultima rulare a cron-ului (timestamp) sau null. */
    public function lastCronRun(): ?int;

    public function audit(string $action, array $data = []): void;
}
