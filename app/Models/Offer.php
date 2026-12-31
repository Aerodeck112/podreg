<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class Offer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'snapshot' => 'array',
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'locked_at' => 'datetime',
            'approval_requested_at' => 'datetime',
            'approval_decided_at' => 'datetime',
            'public_token_expires_at' => 'datetime',
            'public_token_revoked_at' => 'datetime',
            'client_responded_at' => 'datetime',
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'vat_minor' => 'integer',
            'total_minor' => 'integer',
            'vat_rate_bp' => 'integer',
        ];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function items()
    {
        return $this->hasMany(OfferItem::class)->orderBy('position');
    }

    public function sections()
    {
        return $this->hasMany(OfferSection::class)->orderBy('position');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_offer_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function money(string $field): Money
    {
        return Money::of((int) $this->{$field.'_minor'}, $this->currency);
    }
}
