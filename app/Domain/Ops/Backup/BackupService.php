<?php

namespace App\Domain\Ops\Backup;

use App\Domain\Ops\PackageVerifier\PackageVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/**
 * Backup complet: bază de date (JSONL.gz prin PDO) + fișierele private/publice din storage (ZIP), cu verificare și rotație.
 * Un backup = un director în storage/app/backups/<AAAALLZZ-HHMMSS-xxxx>/ cu: db.jsonl.gz, storage.zip, backup.json.
 */
final class BackupService
{
    public function __construct(private readonly ?string $dir = null) {}

    public function dir(): string
    {
        return rtrim($this->dir ?? (string) config('ops.backup.dir'), '/');
    }

    /** @return array<string, mixed> metadatele backupului (conținutul backup.json) */
    public function create(bool $withStorage = true, string $reason = 'manual'): array
    {
        $id = gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
        $path = $this->dir().'/'.$id;
        if (! @mkdir($path, 0700, true) && ! is_dir($path)) {
            throw new RuntimeException('Nu pot crea directorul de backup (permisiuni pe storage/app/backups?).');
        }
        $this->protectDir($this->dir());

        $dumper = new DatabaseDumper((array) config('ops.backup.exclude_tables', []));
        $db = $dumper->dump($path.'/db.jsonl.gz');
        $check = $dumper->verify($path.'/db.jsonl.gz'); // „backup verificat”: se poate reciti integral
        if ($check['rows'] !== $db['rows']) {
            throw new RuntimeException('Verificarea backupului bazei de date a eșuat.');
        }

        $meta = [
            'id' => $id,
            'created_at' => gmdate('c'),
            'reason' => $reason,
            'app_version' => (string) config('podreg.version'),
            'db' => ['file' => 'db.jsonl.gz', 'driver' => $db['driver'], 'tables' => $db['tables'], 'rows' => $db['rows'], 'bytes' => $db['bytes'], 'sha256' => $db['sha256']],
            'storage' => null,
            'verified' => true,
        ];

        if ($withStorage) {
            $meta['storage'] = $this->zipStorage($path.'/storage.zip');
        }

        file_put_contents($path.'/backup.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @chmod($path.'/backup.json', 0600);

        return $meta;
    }

    /** @return array{file: string, files: int, bytes: int, sha256: string} */
    private function zipStorage(string $zipFile): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Nu pot crea arhiva de fișiere.');
        }
        $count = 0;
        foreach ((array) config('ops.backup.include_storage', []) as $rel) {
            $root = storage_path($rel);
            if (! is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                /** @var \SplFileInfo $file */
                if ($file->isLink() || ! $file->isFile() || $file->getFilename() === '.gitignore') {
                    continue;
                }
                $name = $rel.'/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
                $zip->addFile($file->getPathname(), $name);
                $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 6);
                $count++;
            }
        }
        if ($count === 0) {
            $zip->addFromString('GOL.txt', "Nu existau fișiere în storage la momentul backupului.\n");
        }
        if (! $zip->close()) {
            throw new RuntimeException('Nu pot finaliza arhiva de fișiere (spațiu pe disc?).');
        }
        // verificare: arhiva se redeschide și are numărul așteptat de intrări
        $check = new ZipArchive;
        if ($check->open($zipFile, ZipArchive::RDONLY) !== true || $check->numFiles !== max(1, $count)) {
            throw new RuntimeException('Verificarea arhivei de fișiere a eșuat.');
        }
        $check->close();
        @chmod($zipFile, 0600);

        return ['file' => 'storage.zip', 'files' => $count, 'bytes' => (int) filesize($zipFile), 'sha256' => (string) hash_file('sha256', $zipFile)];
    }

    /** @return list<array<string, mixed>> cele mai noi primele */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir().'/*/backup.json') ?: [] as $file) {
            $meta = json_decode((string) file_get_contents($file), true);
            if (is_array($meta) && isset($meta['id'])) {
                $meta['path'] = dirname($file);
                $out[] = $meta;
            }
        }
        usort($out, fn ($a, $b) => strcmp($b['id'], $a['id']));

        return $out;
    }

    public function find(string $id): ?array
    {
        if (! preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id)) {
            return null;
        }
        foreach ($this->list() as $meta) {
            if ($meta['id'] === $id) {
                return $meta;
            }
        }

        return null;
    }

    /** Păstrează cele mai noi $keep backupuri. @return int câte au fost șterse */
    public function rotate(?int $keep = null): int
    {
        $keep = max(1, $keep ?? (int) config('ops.backup.keep', 14));
        $removed = 0;
        foreach (array_slice($this->list(), $keep) as $meta) {
            PackageVerifier::removeDir($meta['path']);
            $removed++;
        }

        return $removed;
    }

    /**
     * Verificare prin restaurare efectivă într-o bază TEMPORARĂ (nu atinge baza reală).
     * SQLite: fișier temporar. MySQL/MariaDB: baza dată în $verifyDatabase sau una temporară creată dacă utilizatorul are drept.
     *
     * @return array{mode: string, tables: int, rows: int, note?: string}
     */
    public function verifyByRestore(string $dbFile, ?string $verifyDatabase = null): array
    {
        $dumper = new DatabaseDumper;
        $info = $dumper->verify($dbFile);

        if ($info['driver'] === 'sqlite') {
            $tmp = tempnam(sys_get_temp_dir(), 'podreg-verify-');
            config(['database.connections.ops_verify' => ['driver' => 'sqlite', 'database' => $tmp, 'prefix' => '', 'foreign_key_constraints' => true]]);
            try {
                $r = $dumper->restore($dbFile, 'ops_verify');
                $this->assertCounts('ops_verify', $info['tables']);
            } finally {
                DB::purge('ops_verify');
                @unlink($tmp);
            }

            return ['mode' => 'restaurare de probă în SQLite temporar', 'tables' => $r['tables'], 'rows' => $r['rows']];
        }

        $base = (array) config('database.connections.'.config('database.default'));
        $created = false;
        if ($verifyDatabase === null) {
            $verifyDatabase = ($base['database'] ?? 'podreg').'_verify_'.bin2hex(random_bytes(3));
            try {
                DB::statement('CREATE DATABASE `'.str_replace('`', '', $verifyDatabase).'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $created = true;
            } catch (\Throwable $e) {
                return [
                    'mode' => 'verificare structurală (fără restaurare de probă)',
                    'tables' => count($info['tables']),
                    'rows' => $info['rows'],
                    'note' => 'Utilizatorul bazei de date nu poate crea o bază temporară (normal pe cPanel). Creează din cPanel o bază goală și rulează: ops:restore <fișier> --verify --verify-database=NUME.',
                ];
            }
        }
        config(['database.connections.ops_verify' => array_merge($base, ['database' => $verifyDatabase])]);
        $ours = false;
        try {
            if (! $created && $dumper->tables(DB::connection('ops_verify')) !== []) {
                throw new RuntimeException("Baza de verificare „{$verifyDatabase}” nu este goală; refuz să o suprascriu.");
            }
            $ours = true; // baza era goală: tot ce apare în ea de aici încolo este copia de probă
            $r = $dumper->restore($dbFile, 'ops_verify');
            $this->assertCounts('ops_verify', $info['tables']);
        } finally {
            if (! $created && $ours) {
                // golim baza de verificare (conține o copie a datelor personale) ca să poată fi refolosită
                try {
                    $verify = DB::connection('ops_verify');
                    $verify->getSchemaBuilder()->disableForeignKeyConstraints();
                    foreach ($dumper->tables($verify) as $table) {
                        $verify->getSchemaBuilder()->drop($table);
                    }
                    $verify->getSchemaBuilder()->enableForeignKeyConstraints();
                } catch (\Throwable) {
                }
            }
            if ($created) {
                try {
                    DB::connection('ops_verify')->statement('DROP DATABASE `'.str_replace('`', '', $verifyDatabase).'`');
                } catch (\Throwable) {
                }
            }
            DB::purge('ops_verify');
        }

        return ['mode' => 'restaurare de probă în baza „'.$verifyDatabase.'”', 'tables' => $r['tables'], 'rows' => $r['rows']];
    }

    /** @param array<string, int> $expected */
    private function assertCounts(string $connection, array $expected): void
    {
        foreach ($expected as $table => $rows) {
            $actual = DB::connection($connection)->table($table)->count();
            if ($actual !== $rows) {
                throw new RuntimeException("Restaurarea de probă diferă la {$table}: {$actual} ≠ {$rows}.");
            }
        }
    }

    /**
     * Există activitate comercială mai nouă decât momentul dat? (încasări, comenzi, cereri) — folosit ca să NU restaurăm peste ea.
     *
     * @return array<string, int> tabel => număr de rânduri mai noi
     */
    public static function businessActivitySince(\DateTimeInterface $moment): array
    {
        $found = [];
        foreach ((array) config('ops.update.business_tables', []) as $table) {
            try {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach (['created_at', 'updated_at', 'paid_at', 'confirmed_at'] as $col) {
                    if (Schema::hasColumn($table, $col)) {
                        $n = DB::table($table)->where($col, '>', $moment->format('Y-m-d H:i:s'))->count();
                        if ($n > 0) {
                            $found[$table] = max($found[$table] ?? 0, $n);
                        }
                    }
                }
            } catch (\Throwable) {
                // tabelul altui modul, cu altă formă: nu putem dovedi că e sigur ⇒ îl tratăm ca activitate
                $found[$table] = max($found[$table] ?? 0, 1);
            }
        }

        return $found;
    }

    public function protectDir(string $dir): void
    {
        if (is_dir($dir) && ! is_file($dir.'/.htaccess')) {
            @file_put_contents($dir.'/.htaccess', "Require all denied\n");
        }
    }
}
