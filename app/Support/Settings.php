<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** Typed access to DB settings with a per-request cache. */
final class Settings
{
    private static ?array $loaded = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        self::$loaded ??= self::load();

        return array_key_exists($key, self::$loaded) ? self::$loaded[$key] : $default;
    }

    public static function set(string $key, mixed $value, string $group = 'general', bool $secret = false): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group, 'is_secret' => $secret]);
        self::flush();
    }

    public static function flush(): void
    {
        self::$loaded = null;
    }

    private static function load(): array
    {
        try {
            return Setting::query()->pluck('value', 'key')->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
