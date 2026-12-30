<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'billing_address' => 'array',
            'marketing_consent_at' => 'datetime',
            'marketing_consent_revoked_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    public function leads()
    {
        return $this->hasMany(Lead::class)->latest();
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    /** Digits only; Romanian national numbers get the 40 prefix so 0752… == +40752… */
    public static function normalizePhone(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        }
        if (strlen($d) === 10 && str_starts_with($d, '0')) {
            $d = '40'.substr($d, 1);
        }

        return $d;
    }
}
