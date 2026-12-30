<?php

namespace App\Domain\Ops\Installer;

use PDO;

/**
 * Verifică conexiunea la baza de date și ce conține, FĂRĂ să modifice nimic.
 * Stări: empty (goală — instalare nouă), app (are tabelele aplicației — doar „continuă / migrare în siguranță”),
 * foreign (are alte tabele — refuz: nu instalăm peste datele altcuiva și nu resetăm nimic).
 */
final class DatabaseProbe
{
    /**
     * @param  array{connection: string, host?: string, port?: string|int, database: string, username?: string, password?: string}  $cfg
     * @return array{ok: bool, state: string, message: string, tables: int, users: int|null, charset: string|null, version: string|null}
     */
    public function probe(array $cfg): array
    {
        $fail = fn (string $m) => ['ok' => false, 'state' => 'error', 'message' => $m, 'tables' => 0, 'users' => null, 'charset' => null, 'version' => null];
        try {
            $pdo = $this->connect($cfg);
        } catch (\Throwable $e) {
            return $fail('Conexiunea a eșuat: '.preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 200)));
        }

        try {
            if ($cfg['connection'] === 'sqlite') {
                $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
                $charset = 'utf-8';
                $version = 'SQLite '.$pdo->query('select sqlite_version()')->fetchColumn();
            } else {
                $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
                $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
                $charset = (string) $pdo->query('SELECT @@character_set_database')->fetchColumn();
                if (! str_starts_with($charset, 'utf8mb4')) {
                    return ['ok' => false, 'state' => 'error', 'message' => "Baza de date folosește setul de caractere „{$charset}”. Creează baza cu utf8mb4 (utf8mb4_unicode_ci).", 'tables' => count($tables), 'users' => null, 'charset' => $charset, 'version' => $version];
                }
            }
        } catch (\Throwable $e) {
            return $fail('Nu pot citi structura bazei: '.mb_substr($e->getMessage(), 0, 200));
        }

        $tables = array_map('strval', $tables);
        if ($tables === []) {
            return ['ok' => true, 'state' => 'empty', 'message' => 'Bază de date goală — instalare nouă.', 'tables' => 0, 'users' => null, 'charset' => $charset, 'version' => $version];
        }

        if (in_array('migrations', $tables, true) && in_array('users', $tables, true)) {
            $users = null;
            try {
                $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            } catch (\Throwable) {
            }

            return ['ok' => true, 'state' => 'app', 'message' => 'Baza conține deja tabelele aplicației ('.count($tables).' tabele). Installerul NU o resetează: va rula doar migrările lipsă.', 'tables' => count($tables), 'users' => $users, 'charset' => $charset, 'version' => $version];
        }

        return ['ok' => false, 'state' => 'foreign', 'message' => 'Baza de date conține '.count($tables).' tabele care nu aparțin acestei aplicații. Installerul nu șterge și nu suprascrie date: creează o bază GOALĂ din cPanel → MySQL Databases.', 'tables' => count($tables), 'users' => null, 'charset' => $charset, 'version' => $version];
    }

    private function connect(array $cfg): PDO
    {
        $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8];
        if ($cfg['connection'] === 'sqlite') {
            if (! is_file($cfg['database'])) {
                if (! is_dir(dirname($cfg['database'])) || ! @touch($cfg['database'])) {
                    throw new \RuntimeException('Nu pot crea fișierul SQLite.');
                }
            }

            return new PDO('sqlite:'.$cfg['database'], null, null, $opt);
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'] ?? '127.0.0.1', (int) ($cfg['port'] ?? 3306), $cfg['database']);
        if (isset($cfg['host']) && str_starts_with($cfg['host'], '/')) {
            $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['database']);
        }

        return new PDO($dsn, (string) ($cfg['username'] ?? ''), (string) ($cfg['password'] ?? ''), $opt);
    }
}
