<?php

namespace App\Models\Shop;

use Illuminate\Database\Eloquent\Model;

/** Regulă de curs aprobată (sursă, dată, valabilitate). Fără ea nu se convertește nimic. */
class FxRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_date' => 'date', 'valid_from' => 'datetime', 'valid_until' => 'datetime', 'approved_at' => 'datetime'];
    }

    public static function activeFor(string $from, string $to): ?self
    {
        return static::where('from_currency', $from)->where('to_currency', $to)->where('status', 'approved')
            ->where('valid_from', '<=', now())->where('valid_until', '>=', now())->orderByDesc('id')->first();
    }

    public function snapshot(): array
    {
        return [
            'fx_rule_id' => $this->id, 'from' => $this->from_currency, 'to' => $this->to_currency, 'rate' => $this->rate,
            'source' => $this->source, 'rate_date' => $this->rate_date->toDateString(),
            'valid_from' => $this->valid_from->toIso8601String(), 'valid_until' => $this->valid_until->toIso8601String(),
        ];
    }
}
