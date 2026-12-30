<?php

namespace App\Domain\Ops\Updater;

use App\Domain\Ops\PackageVerifier\Manifest;
use App\Domain\Ops\PackageVerifier\PackageRejected;
use App\Domain\Ops\PackageVerifier\PackageVerifier;
use App\Domain\Ops\PackageVerifier\VerifiedPackage;
use RuntimeException;
use ZipArchive;

/**
 * Aplică un pachet de actualizare semnat, cu revenire automată.
 *
 *   verificare (semnătură, hash-uri, căi…) → blocare concurentă → verificări prealabile → mod mentenanță
 *   → backup verificat (cod înlocuit + bază de date) în storage/app/updates/last-good/
 *   → comutare fișier cu fișier (copiere + rename; fără symlink) → cache → migrări → health check
 *   → reușită, sau REVENIRE: fișierele vechi înapoi; baza se restaurează doar dacă nu există activitate comercială nouă.
 *
 * Nu atinge niciodată: .env, storage/, cheia de încredere, media. Nu execută scripturi din pachet.
 * Jurnal: array întors + fișier storage/app/updates/runs/<id>.json (tabelul update_runs e scris de apelant).
 */
final class UpdateRunner
{
    /** @var list<array{t: string, step: string, ok: bool, msg: string}> */
    private array $steps = [];

    /** @var resource|null */
    private $lockHandle = null;

    private array $journal = [];

    /** @param callable(string, bool, string): void|null $onStep */
    public function __construct(
        private readonly UpdateEnvironment $env,
        private readonly PackageVerifier $verifier,
        private readonly string $workdir,
        private $onStep = null,
    ) {}

    /**
     * @param  'switch'|'migrate'|'health'|null  $simulateFailure  injectare de defect (doar pentru teste/demonstrație)
     * @return array<string, mixed> jurnalul rulării (status = succeeded)
     *
     * @throws PackageRejected pachet respins (nimic modificat)
     * @throws UpdateFailed eșec (status failed = nimic modificat; rolled_back; rollback_failed)
     */
    public function apply(string $zipPath, ?string $packageName = null, ?string $simulateFailure = null): array
    {
        $id = gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
        $this->steps = [];
        $this->journal = [
            'id' => $id,
            'status' => 'running',
            'from_version' => $this->env->currentVersion(),
            'to_version' => null,
            'package_name' => $packageName ?? basename($zipPath),
            'package_sha256' => is_file($zipPath) ? hash_file('sha256', $zipPath) : null,
            'db_outcome' => null,
            'reject_reason' => null,
            'error' => null,
            'started_at' => gmdate('c'),
            'finished_at' => null,
            'steps' => [],
        ];
        $this->prepareWorkdir();

        if (! $this->acquireLock()) {
            $this->step('lock', false, 'O altă actualizare este deja în curs.');
            $this->finish('failed', 'O altă actualizare este deja în curs. Așteaptă finalizarea ei.');
            throw new UpdateFailed('O altă actualizare este deja în curs. Așteaptă finalizarea ei.', 'failed', $this->journal);
        }

        $staging = $this->workdir.'/staging/'.$id;
        try {
            // 1) verificare completă înainte de orice altceva
            try {
                $lock = is_file($f = $this->env->basePath().'/composer.lock') ? hash_file('sha256', $f) : null;
                $package = $this->verifier->verify($zipPath, $this->env->currentVersion(), $staging, $lock);
            } catch (PackageRejected $e) {
                $this->journal['reject_reason'] = $e->reason;
                $this->step('verify', false, $e->getMessage());
                $this->finish('rejected', $e->getMessage());
                throw $e;
            }
            $manifest = $package->manifest;
            $this->journal['to_version'] = $manifest->version;
            $this->step('verify', true, 'Semnătură validă; '.count($manifest->files).' fișiere verificate (SHA-256), '.$manifest->totalBytes().' octeți.');

            // 2) verificări prealabile (nimic modificat încă)
            try {
                $plan = $this->plan($manifest);
                $this->preflight($manifest, $plan);
                $this->step('preflight', true, count($plan['overwrite']).' fișiere de înlocuit, '.count($plan['add']).' noi, '.count($plan['delete']).' de șters.');
            } catch (\Throwable $e) {
                $this->step('preflight', false, $e->getMessage());
                $this->finish('failed', $e->getMessage());
                throw new UpdateFailed($e->getMessage(), 'failed', $this->journal);
            }

            // 3) mentenanță + backup verificat
            $backupAt = time();
            try {
                $this->env->maintenance(true);
                $this->step('maintenance_on', true, 'Mod mentenanță activ.');
                $lastGood = $this->backup($id, $manifest, $plan);
                $this->step('backup', true, 'Backup verificat: cod ('.$lastGood['code_files'].' fișiere) + bază de date ('.$lastGood['db_rows'].' rânduri) în last-good/.');
            } catch (\Throwable $e) {
                $this->step('backup', false, $e->getMessage());
                $this->safely(fn () => $this->env->maintenance(false));
                $this->finish('failed', 'Backupul a eșuat; actualizarea nu a început. '.$e->getMessage());
                throw new UpdateFailed($this->journal['error'], 'failed', $this->journal);
            }

            // 4) comutare → finalizare; orice eșec de aici ⇒ revenire
            $dbTouched = false;
            try {
                $this->switchFiles($package, $plan, $simulateFailure === 'switch');
                $this->step('switch', true, 'Fișierele noii versiuni sunt active.');
                $this->safely(fn () => function_exists('opcache_reset') && @opcache_reset());

                $dbTouched = true; // din acest punct migrările pot fi rulat parțial
                $result = $this->env->finalize($manifest->version, in_array($simulateFailure, ['migrate', 'health'], true) ? $simulateFailure : null);
                if (! $result['ok']) {
                    throw new RuntimeException("Eșec la „{$result['stage']}”: {$result['detail']}");
                }
                $this->step('finalize', true, 'Cache golit, migrări rulate, verificări de sănătate trecute ('.$result['mode'].').');
            } catch (\Throwable $e) {
                $this->step('activate', false, $e->getMessage());
                $this->rollback($lastGood, $plan, $dbTouched, $backupAt, $e->getMessage());
            }

            $this->env->maintenance(false);
            $this->step('maintenance_off', true, 'Aplicația este din nou disponibilă.');
            $this->finish('succeeded', null);
            $this->pruneRuns();

            return $this->journal;
        } finally {
            PackageVerifier::removeDir($staging);
            $this->releaseLock();
        }
    }

    /** @return array{overwrite: list<string>, add: list<string>, delete: list<string>} */
    private function plan(Manifest $manifest): array
    {
        $overwrite = $add = $delete = [];
        foreach (array_keys($manifest->files) as $path) {
            is_file($this->target($path)) ? $overwrite[] = $path : $add[] = $path;
        }

        // fișiere ale versiunii vechi care nu mai există în cea nouă (doar din manifestul vechi, niciodată „ghicite”)
        $oldManifestFile = $this->env->basePath().'/'.Manifest::FILE;
        if (is_file($oldManifestFile)) {
            try {
                $old = Manifest::fromJson((string) file_get_contents($oldManifestFile));
                foreach (array_keys($old->files) as $path) {
                    if (isset($manifest->files[$path]) || ! is_file($this->target($path))) {
                        continue;
                    }
                    if (! $manifest->vendorIncluded && str_starts_with($path, 'vendor/')) {
                        continue; // pachet fără vendor: nu atingem dependențele instalate
                    }
                    try {
                        $this->verifier->assertSafePath($path);
                        $this->verifier->assertAllowed($path);
                    } catch (PackageRejected) {
                        continue; // zone protejate: nu se șterg niciodată
                    }
                    $delete[] = $path;
                }
            } catch (\Throwable) {
                // manifest vechi ilizibil ⇒ nu ștergem nimic
            }
        }

        return ['overwrite' => $overwrite, 'add' => $add, 'delete' => $delete];
    }

    private function preflight(Manifest $manifest, array $plan): void
    {
        $free = @disk_free_space($this->workdir);
        $need = $manifest->totalBytes() * 2 + 20 * 1024 * 1024;
        if ($free !== false && $free < $need) {
            throw new RuntimeException('Spațiu insuficient pe disc pentru actualizare și backup (necesar ~'.(int) ceil($need / 1048576).' MB).');
        }
        foreach ([...$plan['overwrite'], ...$plan['delete']] as $path) {
            if (! is_writable($this->target($path))) {
                throw new RuntimeException('Fără drept de scriere pe: '.$path);
            }
        }
        $dirs = [];
        foreach ([...$plan['overwrite'], ...$plan['add']] as $path) {
            $dirs[dirname($this->target($path))] = true;
        }
        foreach (array_keys($dirs) as $dir) {
            $probe = $dir;
            while (! is_dir($probe) && $probe !== dirname($probe)) {
                $probe = dirname($probe);
            }
            if (! is_writable($probe)) {
                throw new RuntimeException('Fără drept de scriere în directorul: '.$probe);
            }
        }
    }

    /** @return array{dir: string, code_files: int, db_rows: int, db_file: string, at: int} */
    private function backup(string $id, Manifest $manifest, array $plan): array
    {
        $new = $this->workdir.'/last-good.new';
        PackageVerifier::removeDir($new);
        if (! @mkdir($new, 0700, true)) {
            throw new RuntimeException('Nu pot crea directorul de backup.');
        }

        // codul care urmează să fie înlocuit sau șters — ZIP extractibil din File Manager direct peste aplicație
        $paths = [...$plan['overwrite'], ...$plan['delete']];
        foreach ([Manifest::FILE, Manifest::SIGNATURE_FILE] as $extra) {
            if (is_file($this->env->basePath().'/'.$extra)) {
                $paths[] = $extra;
            }
        }
        sort($paths, SORT_STRING);
        $zip = new ZipArchive;
        if ($zip->open($new.'/code.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Nu pot crea arhiva de cod.');
        }
        $hashes = [];
        foreach ($paths as $path) {
            $src = $this->target($path);
            $hashes[$path] = hash_file('sha256', $src);
            if (! $zip->addFile($src, $path)) {
                throw new RuntimeException('Nu pot salva în backup: '.$path);
            }
            $zip->setCompressionName($path, ZipArchive::CM_DEFLATE, 6);
        }
        if ($paths === []) {
            $zip->addFromString('GOL.txt', "Nimic de salvat.\n");
        }
        if (! $zip->close()) {
            throw new RuntimeException('Nu pot finaliza arhiva de cod (spațiu pe disc?).');
        }
        // verificare: fiecare fișier se poate reciti din arhivă și are același SHA-256
        $check = new ZipArchive;
        if ($check->open($new.'/code.zip', ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Arhiva de cod nu se poate redeschide.');
        }
        foreach ($hashes as $path => $sha) {
            $in = $check->getStream($path);
            if ($in === false) {
                throw new RuntimeException('Lipsește din backup: '.$path);
            }
            $ctx = hash_init('sha256');
            hash_update_stream($ctx, $in);
            fclose($in);
            if (! hash_equals($sha, hash_final($ctx))) {
                throw new RuntimeException('Backup corupt pentru: '.$path);
            }
        }
        $check->close();

        $db = $this->env->backupDatabase($new.'/db.jsonl.gz');

        file_put_contents($new.'/added-files.txt', implode("\n", $plan['add']).($plan['add'] ? "\n" : ''));
        file_put_contents($new.'/info.json', json_encode([
            'run_id' => $id,
            'created_at' => gmdate('c'),
            'from_version' => $this->env->currentVersion(),
            'to_version' => $manifest->version,
            'code_files' => count($hashes),
            'db' => $db,
            'public_path' => $this->env->publicPath(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        file_put_contents($new.'/CITESTE-MA.txt', $this->recoveryText($manifest->version));

        $final = $this->workdir.'/last-good';
        PackageVerifier::removeDir($final.'.old');
        if (is_dir($final)) {
            rename($final, $final.'.old');
        }
        if (! rename($new, $final)) {
            throw new RuntimeException('Nu pot activa directorul last-good.');
        }
        PackageVerifier::removeDir($final.'.old');

        return ['dir' => $final, 'code_files' => count($hashes), 'db_rows' => (int) $db['rows'], 'db_file' => $final.'/db.jsonl.gz', 'at' => time()];
    }

    private function switchFiles(VerifiedPackage $package, array $plan, bool $failHalfway): void
    {
        $paths = array_keys($package->manifest->files);
        $half = intdiv(count($paths), 2);
        foreach ($paths as $i => $path) {
            if ($failHalfway && $i === $half) {
                throw new RuntimeException('Defect simulat în timpul comutării (jumătate din fișiere copiate).');
            }
            $this->putFile($package->stagingDir.'/'.$path, $this->target($path));
        }
        foreach ($plan['delete'] as $path) {
            @unlink($this->target($path));
        }
        $this->putFile($package->stagingDir.'/'.Manifest::FILE, $this->env->basePath().'/'.Manifest::FILE);
        $this->putFile($package->stagingDir.'/'.Manifest::SIGNATURE_FILE, $this->env->basePath().'/'.Manifest::SIGNATURE_FILE);
    }

    /** Copiere în fișier temporar din același director + rename (înlocuire atomică per fișier; fără symlink). */
    private function putFile(string $source, string $target): void
    {
        $dir = dirname($target);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Nu pot crea directorul: '.$dir);
        }
        $tmp = $target.'.upd-tmp';
        if (! @copy($source, $tmp)) {
            @unlink($tmp);
            throw new RuntimeException('Nu pot copia: '.$target);
        }
        @chmod($tmp, is_file($target) ? (fileperms($target) & 0777) : 0644);
        if (! @rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Nu pot înlocui: '.$target);
        }
    }

    /** @return never */
    private function rollback(array $lastGood, array $plan, bool $dbTouched, int $backupAt, string $cause): void
    {
        $from = $this->journal['from_version'];
        try {
            $this->restoreCode($lastGood['dir'], $plan);
            $this->safely(fn () => function_exists('opcache_reset') && @opcache_reset());
            $this->env->clearCaches();
            $this->step('rollback_files', true, 'Fișierele versiunii '.$from.' au fost restaurate din last-good/code.zip.');
        } catch (\Throwable $e) {
            $this->step('rollback_files', false, $e->getMessage());
            $this->finish('rollback_failed', "Actualizarea a eșuat ({$cause}), iar restaurarea fișierelor a eșuat: {$e->getMessage()}. Urmează docs/RECUPERARE.md.");
            throw new UpdateFailed($this->journal['error'], 'rollback_failed', $this->journal);
        }

        if (! $dbTouched) {
            $this->journal['db_outcome'] = 'untouched';
            $this->step('rollback_db', true, 'Baza de date nu a fost atinsă.');
        } else {
            $activity = $this->env->businessActivitySince($backupAt);
            if ($activity !== []) {
                // „nu restaura peste încasări recente”
                $this->journal['db_outcome'] = 'kept_recent_activity';
                $this->step('rollback_db', true, 'Baza de date a fost PĂSTRATĂ: există activitate nouă după backup ('.implode(', ', array_map(fn ($t, $n) => "{$t}: {$n}", array_keys($activity), $activity)).'). Verifică manual migrările aplicate.');
            } else {
                try {
                    $this->env->restoreDatabase($lastGood['db_file']);
                    $this->journal['db_outcome'] = 'restored';
                    $this->step('rollback_db', true, 'Baza de date a fost restaurată din backupul verificat (nicio încasare/comandă/cerere nouă după backup).');
                } catch (\Throwable $e) {
                    $this->journal['db_outcome'] = 'restore_failed';
                    $this->step('rollback_db', false, $e->getMessage());
                    $this->finish('rollback_failed', "Actualizarea a eșuat ({$cause}); fișierele sunt restaurate, dar baza de date NU: {$e->getMessage()}. Urmează docs/RECUPERARE.md.");
                    throw new UpdateFailed($this->journal['error'], 'rollback_failed', $this->journal);
                }
            }
        }

        $health = $this->env->healthAfterRollback((string) $from);
        $this->step('rollback_health', $health['ok'], $health['detail']);
        if (! $health['ok']) {
            $this->finish('rollback_failed', "Actualizarea a eșuat ({$cause}); după revenire verificările nu trec: {$health['detail']}. Aplicația rămâne în mentenanță. Urmează docs/RECUPERARE.md.");
            throw new UpdateFailed($this->journal['error'], 'rollback_failed', $this->journal);
        }

        $this->safely(fn () => $this->env->maintenance(false));
        $this->step('maintenance_off', true, 'Aplicația rulează din nou pe versiunea '.$from.'.');
        $this->finish('rolled_back', 'Actualizarea a eșuat și a fost anulată automat. Cauza: '.$cause);
        throw new UpdateFailed($this->journal['error'], 'rolled_back', $this->journal);
    }

    private function restoreCode(string $lastGoodDir, array $plan): void
    {
        $zip = new ZipArchive;
        if ($zip->open($lastGoodDir.'/code.zip', ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Nu pot deschide last-good/code.zip.');
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $path = $zip->getNameIndex($i);
                if ($path === 'GOL.txt') {
                    continue;
                }
                $target = in_array($path, [Manifest::FILE, Manifest::SIGNATURE_FILE], true) ? $this->env->basePath().'/'.$path : $this->target($path);
                $in = $zip->getStreamIndex($i);
                @mkdir(dirname($target), 0755, true);
                $out = fopen($target.'.upd-tmp', 'wb');
                if ($in === false || $out === false) {
                    throw new RuntimeException('Nu pot restaura: '.$path);
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                if (! rename($target.'.upd-tmp', $target)) {
                    throw new RuntimeException('Nu pot restaura: '.$path);
                }
            }
        } finally {
            $zip->close();
        }
        foreach ($plan['add'] as $path) {
            @unlink($this->target($path));
            @unlink($this->target($path).'.upd-tmp');
        }
        // dacă versiunea veche nu avea manifest, cel nou nu are ce căuta acolo
        $names = [];
        $zip2 = new ZipArchive;
        if ($zip2->open($lastGoodDir.'/code.zip', ZipArchive::RDONLY) === true) {
            for ($i = 0; $i < $zip2->numFiles; $i++) {
                $names[$zip2->getNameIndex($i)] = true;
            }
            $zip2->close();
        }
        foreach ([Manifest::FILE, Manifest::SIGNATURE_FILE] as $f) {
            if (! isset($names[$f])) {
                @unlink($this->env->basePath().'/'.$f);
            }
        }
    }

    /** Cale reală pentru o cale din pachet (public/ poate fi mutat în public_html). */
    private function target(string $path): string
    {
        if (str_starts_with($path, 'public/')) {
            return rtrim($this->env->publicPath(), '/').'/'.substr($path, 7);
        }

        return $this->env->basePath().'/'.$path;
    }

    private function recoveryText(string $toVersion): string
    {
        $from = $this->journal['from_version'];

        return <<<TXT
        PODREG — copie de siguranță dinaintea actualizării {$from} → {$toVersion}
        =====================================================================
        Conținut:
          code.zip         fișierele versiunii {$from} care au fost înlocuite sau șterse
          added-files.txt  fișierele NOI aduse de actualizare (de șters la revenirea manuală)
          db.jsonl.gz      baza de date dinaintea actualizării (restaurare: php artisan ops:restore <cale> --force)
          info.json        detalii

        Revenire manuală din cPanel → File Manager (dacă panoul /admin nu pornește):
          1. Creează fișierul gol  storage/framework/down  (pune site-ul în mentenanță) — opțional.
          2. Copiază code.zip în directorul aplicației (cel care conține artisan) și alege „Extract” peste fișierele existente.
             Dacă directorul public este separat (public_html), mută apoi conținutul folderului public/ extras în public_html.
          3. Șterge fișierele listate în added-files.txt.
          4. Șterge toate fișierele *.php din bootstrap/cache/ (NU și .gitignore).
          5. Șterge storage/framework/down și storage/framework/maintenance.php.
          6. NU restaura baza de date dacă după actualizare au intrat cereri, comenzi sau încasări. Cere asistență VITIM.
        Ghid complet: docs/RECUPERARE.md
        TXT;
    }

    private function prepareWorkdir(): void
    {
        foreach ([$this->workdir, $this->workdir.'/staging', $this->workdir.'/runs'] as $dir) {
            if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
                throw new UpdateFailed('Nu pot crea directorul de lucru pentru actualizări: '.$dir);
            }
        }
        if (! is_file($this->workdir.'/.htaccess')) {
            @file_put_contents($this->workdir.'/.htaccess', "Require all denied\n");
        }
    }

    private function acquireLock(): bool
    {
        $this->lockHandle = fopen($this->workdir.'/update.lock', 'c+');
        if ($this->lockHandle === false || ! flock($this->lockHandle, LOCK_EX | LOCK_NB)) {
            $this->lockHandle && fclose($this->lockHandle);
            $this->lockHandle = null;

            return false;
        }
        ftruncate($this->lockHandle, 0);
        fwrite($this->lockHandle, json_encode(['pid' => getmypid(), 'at' => gmdate('c')]));
        fflush($this->lockHandle);

        return true;
    }

    private function releaseLock(): void
    {
        if ($this->lockHandle) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
            $this->lockHandle = null;
        }
    }

    private function step(string $step, bool $ok, string $msg): void
    {
        $this->steps[] = ['t' => gmdate('c'), 'step' => $step, 'ok' => $ok, 'msg' => $msg];
        $this->journal['steps'] = $this->steps;
        $this->persist();
        if ($this->onStep) {
            ($this->onStep)($step, $ok, $msg);
        }
    }

    private function finish(string $status, ?string $error): void
    {
        $this->journal['status'] = $status;
        $this->journal['error'] = $error;
        $this->journal['finished_at'] = gmdate('c');
        $this->persist();
    }

    private function persist(): void
    {
        @file_put_contents($this->workdir.'/runs/'.$this->journal['id'].'.json', json_encode($this->journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function pruneRuns(): void
    {
        $files = glob($this->workdir.'/runs/*.json') ?: [];
        rsort($files);
        foreach (array_slice($files, 50) as $f) {
            @unlink($f);
        }
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable) {
        }
    }
}
