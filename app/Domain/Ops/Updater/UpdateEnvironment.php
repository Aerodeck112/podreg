<?php

namespace App\Domain\Ops\Updater;

/** Tot ce atinge aplicația vie în timpul unei actualizări (separat de logica de fișiere, ca să poată fi testat). */
interface UpdateEnvironment
{
    public function basePath(): string;

    /** Directorul public real (poate fi public_html, diferit de <app>/public). */
    public function publicPath(): string;

    public function currentVersion(): string;

    public function maintenance(bool $on): void;

    /** @return array{file: string, rows: int, sha256: string} backup verificat (recitit integral) */
    public function backupDatabase(string $file): array;

    public function restoreDatabase(string $file): void;

    /** @return array<string, int> tabele cu activitate comercială după momentul dat (UTC) */
    public function businessActivitySince(int $timestamp): array;

    /**
     * Pașii de după comutare, pe codul NOU: golire cache, migrări, health check.
     *
     * @return array{ok: bool, stage: string, detail: string, migrated: bool, mode: string}
     */
    public function finalize(string $expectedVersion, ?string $simulateFailure = null): array;

    /** Verificare după revenire, pe codul vechi. @return array{ok: bool, detail: string} */
    public function healthAfterRollback(string $expectedVersion): array;

    public function clearCaches(): void;
}
