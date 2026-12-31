<?php

namespace App\Domain\Ops\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Dump și restaurare a bazei de date exclusiv prin PDO (fără mysqldump, fără SSH), pe tabele, în fișier JSONL comprimat (gzip).
 *
 * Format (o înregistrare JSON pe linie):
 *   {"podreg_backup":1,"driver":"mysql","created_at":"...","app_version":"...","tables":[...]}
 *   {"table":"leads","create":["CREATE TABLE ..."],"columns":["id",...],"data":true}
 *   {"r":[1,"POD-2027-0001",...]}                      ← rândurile
 *   {"end":"leads","rows":42,"sha256":"..."}           ← control per tabel
 *   {"done":true,"tables":31,"rows":1234}
 *
 * Structura (CREATE) e specifică motorului, deci restaurarea se face pe același tip de bază (SQLite→SQLite, MySQL/MariaDB→MySQL/MariaDB).
 */
final class DatabaseDumper
{
    private const CHUNK = 500;

    /** @param list<string> $structureOnly tabele la care se salvează doar structura (cache, sesiuni, joburi) */
    public function __construct(private readonly array $structureOnly = []) {}

    /** @return array{file: string, tables: int, rows: int, bytes: int, sha256: string, driver: string} */
    public function dump(string $file, ?string $connection = null): array
    {
        $db = DB::connection($connection);
        $driver = $this->family($db);
        $tables = $this->tables($db);

        @mkdir(dirname($file), 0700, true);
        $tmp = $file.'.part';
        $gz = gzopen($tmp, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("Nu pot scrie backupul: {$file}");
        }

        $this->line($gz, [
            'podreg_backup' => 1,
            'driver' => $driver,
            'created_at' => gmdate('c'),
            'app_version' => trim((string) @file_get_contents(base_path('VERSION'))),
            'tables' => $tables,
        ]);

        $totalRows = 0;
        foreach ($tables as $table) {
            $columns = array_map(fn ($c) => $c['name'], $db->getSchemaBuilder()->getColumns($table));
            $withData = ! in_array($table, $this->structureOnly, true);
            $this->line($gz, ['table' => $table, 'create' => $this->createStatements($db, $driver, $table), 'columns' => $columns, 'data' => $withData]);

            $rows = 0;
            $ctx = hash_init('sha256');
            if ($withData) {
                $order = $this->orderBy($db, $table);
                $q = fn () => $db->table($table)->select($columns);
                $emit = function ($row) use ($gz, $ctx, &$rows): void {
                    $json = json_encode(['r' => array_map([$this, 'encodeValue'], array_values((array) $row))], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
                    hash_update($ctx, $json."\n");
                    gzwrite($gz, $json."\n");
                    $rows++;
                };
                if ($order === []) {
                    foreach ($q()->get() as $row) {
                        $emit($row);
                    }
                } else {
                    $offset = 0;
                    do {
                        $query = $q();
                        foreach ($order as $col) {
                            $query->orderBy($col);
                        }
                        $batch = $query->offset($offset)->limit(self::CHUNK)->get();
                        foreach ($batch as $row) {
                            $emit($row);
                        }
                        $offset += self::CHUNK;
                    } while ($batch->count() === self::CHUNK);
                }
            }
            $this->line($gz, ['end' => $table, 'rows' => $rows, 'sha256' => hash_final($ctx)]);
            $totalRows += $rows;
        }

        $this->line($gz, ['done' => true, 'tables' => count($tables), 'rows' => $totalRows]);
        gzclose($gz);
        if (! rename($tmp, $file)) {
            throw new RuntimeException('Nu pot finaliza fișierul de backup.');
        }
        @chmod($file, 0600);

        return ['file' => $file, 'tables' => count($tables), 'rows' => $totalRows, 'bytes' => (int) filesize($file), 'sha256' => (string) hash_file('sha256', $file), 'driver' => $driver];
    }

    /**
     * Recitește integral fișierul și verifică structura, numărul de rânduri și sumele de control.
     *
     * @return array{driver: string, created_at: string, app_version: string, tables: array<string, int>, rows: int}
     */
    public function verify(string $file): array
    {
        $header = null;
        $counts = [];
        $done = false;
        $this->read($file, function (string $kind, array $rec) use (&$header, &$counts, &$done): void {
            if ($kind === 'header') {
                $header = $rec;
            } elseif ($kind === 'end') {
                $counts[$rec['end']] = $rec['rows'];
            } elseif ($kind === 'done') {
                $done = true;
            }
        });
        if (! $header || ! $done) {
            throw new RuntimeException('Backup incomplet (lipsește antetul sau marcajul de final).');
        }
        if (array_values($header['tables']) !== array_keys($counts)) {
            throw new RuntimeException('Backup incomplet: lista de tabele nu corespunde.');
        }

        return [
            'driver' => (string) $header['driver'],
            'created_at' => (string) $header['created_at'],
            'app_version' => (string) ($header['app_version'] ?? ''),
            'tables' => $counts,
            'rows' => array_sum($counts),
        ];
    }

    /**
     * Restaurare completă: șterge toate tabelele conexiunii țintă, recreează structura din backup și inserează datele.
     *
     * @return array{tables: int, rows: int}
     */
    public function restore(string $file, ?string $connection = null): array
    {
        $info = $this->verify($file); // nu atingem baza dacă fișierul e corupt
        $db = DB::connection($connection);
        $driver = $this->family($db);
        if ($driver !== $info['driver']) {
            throw new RuntimeException("Backupul este pentru „{$info['driver']}”, iar baza țintă este „{$driver}”.");
        }

        if ($db->transactionLevel() > 0) {
            throw new RuntimeException('Restaurarea nu poate rula în interiorul unei tranzacții deschise.');
        }

        $schema = $db->getSchemaBuilder();
        $schema->disableForeignKeyConstraints();
        try {
            foreach ($this->tables($db) as $existing) {
                $schema->drop($existing); // tabel cu tabel (fără VACUUM / fără drepturi speciale)
            }
            $table = null;
            $columns = [];
            $buffer = [];
            $deferred = []; // indexuri SQLite: după date
            $flush = function () use (&$buffer, &$table, $db): void {
                if ($buffer !== [] && $table !== null) {
                    $db->table($table)->insert($buffer);
                }
                $buffer = [];
            };
            $this->read($file, function (string $kind, array $rec) use (&$table, &$columns, &$buffer, &$deferred, $flush, $db): void {
                if ($kind === 'table') {
                    $table = $rec['table'];
                    $columns = $rec['columns'];
                    foreach ($rec['create'] as $i => $sql) {
                        $i === 0 ? $db->unprepared($sql) : $deferred[] = $sql;
                    }
                } elseif ($kind === 'row') {
                    $buffer[] = array_combine($columns, array_map([$this, 'decodeValue'], $rec['r']));
                    if (count($buffer) >= max(1, intdiv(400, max(1, count($columns))))) {
                        $flush();
                    }
                } elseif ($kind === 'end') {
                    $flush();
                    $actual = $db->table($rec['end'])->count();
                    if ($actual !== $rec['rows']) {
                        throw new RuntimeException("Restaurare incompletă pentru {$rec['end']}: {$actual} din {$rec['rows']} rânduri.");
                    }
                }
            });
            foreach ($deferred as $sql) {
                $db->unprepared($sql);
            }
        } finally {
            $schema->enableForeignKeyConstraints();
        }

        return ['tables' => count($info['tables']), 'rows' => $info['rows']];
    }

    /** @param callable(string, array): void $on  kind = header|table|row|end|done */
    private function read(string $file, callable $on): void
    {
        $gz = @gzopen($file, 'rb');
        if ($gz === false) {
            throw new RuntimeException("Nu pot citi backupul: {$file}");
        }
        try {
            $n = 0;
            $ctx = null;
            $rows = 0;
            $current = null;
            while (($line = gzgets($gz)) !== false) {
                $n++;
                $rec = json_decode($line, true);
                if (! is_array($rec)) {
                    throw new RuntimeException("Backup corupt la linia {$n}.");
                }
                if ($n === 1) {
                    if (($rec['podreg_backup'] ?? null) !== 1 || ! is_array($rec['tables'] ?? null)) {
                        throw new RuntimeException('Fișierul nu este un backup PODREG.');
                    }
                    $on('header', $rec);
                } elseif (isset($rec['table'])) {
                    $current = $rec['table'];
                    $ctx = hash_init('sha256');
                    $rows = 0;
                    $on('table', $rec);
                } elseif (array_key_exists('r', $rec)) {
                    if ($ctx === null) {
                        throw new RuntimeException("Backup corupt: rând fără tabel la linia {$n}.");
                    }
                    hash_update($ctx, $line);
                    $rows++;
                    $on('row', $rec);
                } elseif (isset($rec['end'])) {
                    if ($ctx === null || $rec['end'] !== $current || $rec['rows'] !== $rows || ! hash_equals((string) $rec['sha256'], hash_final($ctx))) {
                        throw new RuntimeException("Backup corupt: suma de control nu corespunde pentru tabelul {$rec['end']}.");
                    }
                    $ctx = null;
                    $on('end', $rec);
                } elseif (! empty($rec['done'])) {
                    $on('done', $rec);
                }
            }
            if (! gzeof($gz)) {
                throw new RuntimeException('Backup trunchiat.');
            }
        } finally {
            gzclose($gz);
        }
    }

    /** @return list<string> */
    public function tables(Connection $db): array
    {
        $names = [];
        // MySQL: strict baza conexiunii (un utilizator cPanel poate vedea mai multe baze de date)
        $schema = $db->getDriverName() === 'sqlite' ? null : $db->getDatabaseName();
        foreach ($db->getSchemaBuilder()->getTables($schema) as $t) {
            $name = $t['name'];
            if (! str_starts_with($name, 'sqlite_')) {
                $names[] = $name;
            }
        }
        sort($names, SORT_STRING);

        return $names;
    }

    /** @return list<string> */
    private function createStatements(Connection $db, string $driver, string $table): array
    {
        if ($driver === 'sqlite') {
            $out = [];
            foreach ($db->select('SELECT type, sql FROM sqlite_master WHERE tbl_name = ? AND sql IS NOT NULL ORDER BY CASE type WHEN \'table\' THEN 0 ELSE 1 END, name', [$table]) as $row) {
                $out[] = $row->sql;
            }

            return $out;
        }
        if ($driver === 'mysql') {
            $row = (array) $db->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');

            return [(string) ($row['Create Table'] ?? array_values($row)[1])];
        }

        throw new RuntimeException("Motor de bază de date nesuportat pentru backup: {$driver}");
    }

    /** @return list<string> */
    private function orderBy(Connection $db, string $table): array
    {
        foreach ($db->getSchemaBuilder()->getIndexes($table) as $index) {
            if (! empty($index['primary'])) {
                return array_values($index['columns']);
            }
        }

        return [];
    }

    private function family(Connection $db): string
    {
        return match ($db->getDriverName()) {
            'mysql', 'mariadb' => 'mysql',
            'sqlite' => 'sqlite',
            default => $db->getDriverName(),
        };
    }

    private function encodeValue(mixed $v): mixed
    {
        if (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
            return ['b64' => base64_encode($v)];
        }
        if (is_resource($v)) {
            return ['b64' => base64_encode((string) stream_get_contents($v))];
        }

        return $v;
    }

    private function decodeValue(mixed $v): mixed
    {
        return is_array($v) && isset($v['b64']) ? base64_decode($v['b64']) : $v;
    }

    /** @param resource $gz */
    private function line($gz, array $rec): void
    {
        gzwrite($gz, json_encode($rec, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
    }
}
