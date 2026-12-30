<?php

namespace App\Domain\Offers;

use App\Models\Offer;
use App\Support\Settings;

/**
 * Private offer link. The raw token (32 random bytes, hex) exists only in the e-mail / the one-time
 * admin notification; the database keeps its SHA-256 only. Links expire and can be revoked or reissued.
 */
class OfferLink
{
    public const OK = 'ok';

    public const NOT_FOUND = 'not_found';

    public const REVOKED = 'revoked';

    public const EXPIRED = 'expired';

    public const SUPERSEDED = 'superseded';

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Issue (or reissue — the previous token stops working). Returns the RAW token, shown/sent once. */
    public function issue(Offer $offer, ?int $days = null): string
    {
        $days ??= (int) Settings::get('crm.offer_link_days', 30);
        $token = bin2hex(random_bytes(32));
        $offer->forceFill([
            'public_token_hash' => self::hash($token),
            'public_token_expires_at' => now()->addDays(max(1, $days)),
            'public_token_revoked_at' => null,
        ])->save();

        return $token;
    }

    public function revoke(Offer $offer): void
    {
        if ($offer->public_token_hash && ! $offer->public_token_revoked_at) {
            $offer->forceFill(['public_token_revoked_at' => now()])->save();
            $offer->lead?->log('offer.link_revoked', "Linkul privat al ofertei {$offer->number} v{$offer->version_no} a fost revocat.", ['offer_id' => $offer->id]);
        }
    }

    /** @return array{0:string,1:?Offer} [state, offer] */
    public function resolve(string $token): array
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return [self::NOT_FOUND, null];
        }
        $offer = Offer::where('public_token_hash', self::hash($token))->first();
        if (! $offer || ! $offer->isLocked()) {
            return [self::NOT_FOUND, null];
        }
        if ($offer->public_token_revoked_at) {
            return [self::REVOKED, $offer];
        }
        if (! $offer->public_token_expires_at || $offer->public_token_expires_at->isPast()) {
            return [self::EXPIRED, $offer];
        }
        if ($offer->status === 'superseded') {
            return [self::SUPERSEDED, $offer];
        }

        return [self::OK, $offer];
    }

    public static function url(string $token): string
    {
        return route('crm.offer.public', ['token' => $token]);
    }
}
