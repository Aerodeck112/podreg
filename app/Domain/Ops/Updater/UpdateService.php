<?php

namespace App\Domain\Ops\Updater;

use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\PackageVerifier\PackageVerifier;
use App\Domain\Ops\Security\Audit;
use Illuminate\Support\Facades\Schema;

/** Punctul unic de intrare pentru Admin → Actualizări și pentru comanda ops:update-apply: rulează + jurnal DB + audit. */
final class UpdateService
{
    /**
     * @return array<string, mixed> jurnalul rulării reușite
     *
     * @throws PackageRejected|UpdateFailed
     */
    public function apply(string $zipPath, ?string $originalName = null, ?int $userId = null, ?string $simulateFailure = null, ?callable $onStep = null): array
    {
        if (app()->environment('production')) {
            $simulateFailure = null;
        }
        $workdir = (string) config('ops.update.workdir');
        $runner = new UpdateRunner(new LaravelUpdateEnvironment, PackageVerifier::fromConfig(), $workdir, $onStep);

        Audit::log('update.started', null, null, ['package' => $originalName ?? basename($zipPath), 'sha256' => @hash_file('sha256', $zipPath)], $userId);
        try {
            $journal = $runner->apply($zipPath, $originalName, $simulateFailure);
        } catch (PackageRejected $e) {
            $journal = $this->lastJournal($workdir);
            $this->record($journal, $userId);
            Audit::log('update.rejected', null, null, ['reason' => $e->reason, 'message' => $e->getMessage()], $userId);
            throw $e;
        } catch (UpdateFailed $e) {
            $this->record($e->journal ?? $this->lastJournal($workdir), $userId);
            Audit::log('update.'.$e->status, null, null, ['message' => $e->getMessage()], $userId);
            throw $e;
        }
        $this->record($journal, $userId);
        Audit::log('update.succeeded', null, null, ['from' => $journal['from_version'], 'to' => $journal['to_version']], $userId);

        return $journal;
    }

    /** Scrie/actualizează rândul din update_runs (după o restaurare de DB rândul dispare — îl refacem din jurnalul pe disc). */
    public function record(?array $journal, ?int $userId = null): void
    {
        if (! $journal) {
            return;
        }
        try {
            if (! Schema::hasTable('update_runs')) {
                return;
            }
            UpdateRun::updateOrCreate(['uuid' => $this->uuid($journal['id'])], [
                'user_id' => $userId,
                'from_version' => $journal['from_version'],
                'to_version' => $journal['to_version'],
                'status' => $journal['status'],
                'db_outcome' => $journal['db_outcome'],
                'package_name' => mb_substr((string) $journal['package_name'], 0, 190),
                'package_sha256' => $journal['package_sha256'],
                'reject_reason' => $journal['reject_reason'],
                'error' => $journal['error'],
                'steps' => $journal['steps'],
                'started_at' => $journal['started_at'] ? date('Y-m-d H:i:s', strtotime($journal['started_at'])) : null,
                'finished_at' => $journal['finished_at'] ? date('Y-m-d H:i:s', strtotime($journal['finished_at'])) : null,
            ]);
        } catch (\Throwable) {
            // jurnalul pe disc rămâne sursa de adevăr
        }
    }

    /** Reimportă în tabel jurnalele de pe disc care lipsesc (ex. după o restaurare a bazei). */
    public function syncFromDisk(): void
    {
        foreach (glob(config('ops.update.workdir').'/runs/*.json') ?: [] as $file) {
            $journal = json_decode((string) file_get_contents($file), true);
            if (is_array($journal) && isset($journal['id']) && ! UpdateRun::where('uuid', $this->uuid($journal['id']))->exists()) {
                $this->record($journal);
            }
        }
    }

    private function lastJournal(string $workdir): ?array
    {
        $files = glob($workdir.'/runs/*.json') ?: [];
        rsort($files);

        return $files ? json_decode((string) file_get_contents($files[0]), true) : null;
    }

    private function uuid(string $id): string
    {
        $h = md5('podreg-update-'.$id);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-'.substr($h, 12, 4).'-'.substr($h, 16, 4).'-'.substr($h, 20, 12);
    }
}
