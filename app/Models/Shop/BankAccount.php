<?php

namespace App\Models\Shop;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Conturi versionate: o schimbare creează o versiune nouă; comenzile păstrează snapshot-ul propriu. */
class BankAccount extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'approved_at' => 'datetime', 'retired_at' => 'datetime', 'version' => 'integer'];
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function activeFor(string $currency): ?self
    {
        return static::where('currency', strtoupper($currency))->where('is_active', true)
            ->whereNotNull('approved_at')->whereNull('retired_at')->orderByDesc('version')->first();
    }

    public function snapshot(): array
    {
        return [
            'bank_account_id' => $this->id, 'version' => $this->version, 'beneficiary' => $this->beneficiary,
            'bank_name' => $this->bank_name, 'iban' => $this->iban, 'swift' => $this->swift, 'currency' => $this->currency,
        ];
    }

    public static function normalizeIban(string $iban): string
    {
        return strtoupper(preg_replace('/\s+/', '', $iban));
    }

    /** ISO 13616 mod-97 check. */
    public static function ibanIsValid(string $iban): bool
    {
        $iban = self::normalizeIban($iban);
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        $moved = substr($iban, 4).substr($iban, 0, 4);
        $num = '';
        foreach (str_split($moved) as $ch) {
            $num .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }
        $rem = 0;
        foreach (str_split($num) as $d) {
            $rem = ($rem * 10 + (int) $d) % 97;
        }

        return $rem === 1;
    }

    public function ibanFormatted(): string
    {
        return trim(chunk_split($this->iban, 4, ' '));
    }
}
