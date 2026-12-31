<?php

namespace App\Domain\Chat;

use App\Support\Settings;

/** Setările asistentului: valoarea din panou (`settings`, prefix `chat.`) are prioritate față de config/chat.php. */
final class ChatSettings
{
    public const GROUP = 'chat';

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = Settings::get('chat.'.$key);

        return $v !== null && $v !== '' ? $v : config('chat.'.$key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        Settings::set('chat.'.$key, $value, self::GROUP);
    }

    public static function enabled(): bool
    {
        return (bool) self::get('enabled', true);
    }

    /** @return string[] */
    public static function list(string $key): array
    {
        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) self::get($key, [])), fn ($v) => $v !== ''));
    }

    /** USD → milionimi de USD (int), ca să nu lucrăm cu float la însumare. */
    public static function limitMicro(string $key): int
    {
        return (int) round(((float) self::get('limits.'.$key, 0)) * 1_000_000);
    }
}
