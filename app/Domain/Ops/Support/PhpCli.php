<?php

namespace App\Domain\Ops\Support;

/** Găsește binarul PHP CLI (pentru linia de cron și pentru pașii rulați în proces separat). */
final class PhpCli
{
    /** @return list<string> */
    public static function candidates(): array
    {
        $v = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
        $list = [];
        if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true) && PHP_BINARY !== '') {
            $list[] = PHP_BINARY;
        }

        return array_values(array_unique([...$list,
            "/opt/cpanel/ea-php{$v}/root/usr/bin/php",
            "/opt/alt/php{$v}/usr/bin/php",
            '/usr/local/bin/ea-php'.$v,
            PHP_BINDIR.'/php',
            '/usr/local/bin/php',
            '/usr/bin/php',
        ]));
    }

    public static function detect(): ?string
    {
        foreach (self::candidates() as $path) {
            if (@is_file($path) && @is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function canSpawn(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('proc_open', $disabled, true) && self::detect() !== null;
    }

    /**
     * Rulează `php artisan <args>` într-un proces nou. @return array{code: int, output: string}|null  null = nu se poate porni
     *
     * @param  list<string>  $args
     */
    public static function artisan(string $basePath, array $args, int $timeout = 300): ?array
    {
        if (! self::canSpawn()) {
            return null;
        }
        $cmd = array_merge([self::detect(), $basePath.'/artisan'], $args);
        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $basePath);
        if (! is_resource($proc)) {
            return null;
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $start = time();
        do {
            $status = proc_get_status($proc);
            $out .= stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
            if (! $status['running']) {
                break;
            }
            if (time() - $start > $timeout) {
                proc_terminate($proc);
                $out .= "\n[timeout după {$timeout}s]";
                break;
            }
            usleep(50000);
        } while (true);
        $out .= stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = $status['running'] ? 124 : (int) $status['exitcode'];
        proc_close($proc);

        return ['code' => $code, 'output' => $out];
    }
}
