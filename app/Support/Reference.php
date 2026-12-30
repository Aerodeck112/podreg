<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Gap-tolerant, collision-free yearly counters (replaces legacy MAX(id)+1). */
final class Reference
{
    public static function next(string $name, ?string $prefix = null, int $pad = 5): string
    {
        $year = (int) now()->format('Y');
        $value = DB::transaction(function () use ($name, $year) {
            DB::table('sequences')->insertOrIgnore(['name' => $name, 'year' => $year, 'value' => 0]);
            $row = DB::table('sequences')->where('name', $name)->where('year', $year)->lockForUpdate()->first();
            $next = (int) $row->value + 1;
            DB::table('sequences')->where('name', $name)->where('year', $year)->update(['value' => $next]);

            return $next;
        });
        $prefix ??= config('podreg.reference_prefix', 'POD');

        return sprintf('%s-%d-%s', $prefix, $year, str_pad((string) $value, $pad, '0', STR_PAD_LEFT));
    }

    /** Make sure the counter is at least $value (used by the legacy importer). */
    public static function bump(string $name, int $year, int $value): void
    {
        DB::table('sequences')->insertOrIgnore(['name' => $name, 'year' => $year, 'value' => 0]);
        DB::table('sequences')->where('name', $name)->where('year', $year)->where('value', '<', $value)->update(['value' => $value]);
    }
}
