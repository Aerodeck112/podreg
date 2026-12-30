<?php

namespace App\Domain\Ops\Installer;

use RuntimeException;

/** Scrie .env pornind de la .env.example (păstrează comentariile), cu permisiuni restrictive. Păstrează APP_KEY existent. */
final class EnvWriter
{
    public function __construct(private readonly string $basePath) {}

    public function existingKey(): ?string
    {
        $file = $this->basePath.'/.env';
        if (is_file($file) && preg_match('/^APP_KEY=(\S+)\s*$/m', (string) file_get_contents($file), $m) && strlen($m[1]) > 20) {
            return trim($m[1], '"\'');
        }

        return null;
    }

    public static function generateKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    /**
     * @param  array<string, string|int|bool|null>  $values
     * @return string APP_KEY folosit
     */
    public function write(array $values): string
    {
        $template = is_file($this->basePath.'/.env.example') ? (string) file_get_contents($this->basePath.'/.env.example') : '';
        $values['APP_KEY'] = $this->existingKey() ?? self::generateKey(); // reluarea instalării NU schimbă cheia

        $content = $template;
        foreach ($values as $key => $value) {
            $line = $key.'='.self::format($value);
            $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $content)) {
                $content = preg_replace($pattern, addcslashes($line, '\\$'), $content, 1);
            } else {
                $content = rtrim($content)."\n".$line."\n";
            }
        }

        $file = $this->basePath.'/.env';
        $tmp = $file.'.tmp-'.bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            throw new RuntimeException('Nu pot scrie .env (permisiuni pe directorul aplicației).');
        }
        @chmod($tmp, 0600);
        if (! @rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Nu pot activa fișierul .env.');
        }

        return (string) $values['APP_KEY'];
    }

    public static function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $value = (string) $value;
        if (preg_match('/[\r\n]/', $value)) {
            throw new RuntimeException('Valorile de configurare nu pot conține linii noi.');
        }
        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@+=-]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
