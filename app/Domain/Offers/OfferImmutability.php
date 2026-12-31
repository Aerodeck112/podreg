<?php

namespace App\Domain\Offers;

use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\OfferSection;

/**
 * Model-level guard: once an offer version is locked (sent), its commercial content can no longer change —
 * whatever code path tries (Filament, tinker, importer). Only lifecycle fields remain writable.
 * Registered once per process via register().
 */
final class OfferImmutability
{
    /** Fields that may still change on a locked version (lifecycle, link, client response). */
    public const MUTABLE_WHEN_LOCKED = [
        'status', 'public_token_hash', 'public_token_expires_at', 'public_token_revoked_at',
        'client_response', 'client_response_note', 'client_responded_at', 'updated_at',
    ];

    /** Dispatcher the listeners are attached to (a new application instance — e.g. each test — gets a new one). */
    private static ?int $dispatcherId = null;

    public static function register(): void
    {
        QuoteApproval::register(); // same boot hook (AppServiceProvider): quotes prepared for approval

        $dispatcher = Offer::getEventDispatcher();
        if ($dispatcher === null || self::$dispatcherId === spl_object_id($dispatcher)) {
            return;
        }
        self::$dispatcherId = spl_object_id($dispatcher);

        Offer::updating(function (Offer $offer) {
            if ($offer->getOriginal('locked_at') === null) {
                return;
            }
            $illegal = array_diff(array_keys($offer->getDirty()), self::MUTABLE_WHEN_LOCKED);
            if ($illegal) {
                throw OfferLockedException::for((string) $offer->number, (int) $offer->version_no);
            }
        });
        Offer::deleting(function (Offer $offer) {
            if ($offer->getOriginal('locked_at') !== null) {
                throw OfferLockedException::for((string) $offer->number, (int) $offer->version_no);
            }
        });

        $guardChild = function (OfferItem|OfferSection $child) {
            $offerId = $child->getOriginal('offer_id') ?? $child->offer_id;
            $offer = $offerId ? Offer::query()->select(['id', 'number', 'version_no', 'locked_at'])->find($offerId) : null;
            if ($offer?->locked_at !== null) {
                throw OfferLockedException::for((string) $offer->number, (int) $offer->version_no);
            }
        };
        foreach ([OfferItem::class, OfferSection::class] as $model) {
            $model::saving($guardChild);
            $model::deleting($guardChild);
        }
    }

    public static function assertEditable(Offer $offer): void
    {
        // the database is the authority: a stale or tampered in-memory instance must not open a locked version
        if ($offer->isLocked() || ($offer->exists && Offer::whereKey($offer->getKey())->whereNotNull('locked_at')->exists())) {
            throw OfferLockedException::for((string) $offer->number, (int) $offer->version_no);
        }
    }
}
