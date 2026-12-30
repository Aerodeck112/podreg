<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'utilities' => 'array',
            'utm' => 'array',
            'consents' => 'array',
            'score_breakdown' => 'array',
            'budget_unknown' => 'boolean',
            'wants_call' => 'boolean',
            'needs_human' => 'boolean',
            'next_action_at' => 'datetime',
            'first_response_at' => 'datetime',
            'status' => LeadStatus::class,
            'estimate_total_minor' => 'integer',
        ];
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function notes()
    {
        return $this->hasMany(LeadNote::class)->latest();
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function activities()
    {
        return $this->hasMany(Activity::class)->latest('created_at');
    }

    public function documents()
    {
        return $this->hasMany(LeadDocument::class);
    }

    public function offers()
    {
        return $this->hasMany(Offer::class);
    }

    public function outbox()
    {
        return $this->morphMany(OutboxMessage::class, 'related');
    }

    public function effectivePriority(): string
    {
        return $this->priority_override ?: $this->priority;
    }

    public function estimate(): ?Money
    {
        return $this->estimate_total_minor === null || ! $this->estimate_currency ? null : Money::of($this->estimate_total_minor, $this->estimate_currency);
    }

    public function log(string $type, string $description, array $meta = [], ?int $userId = null): Activity
    {
        return $this->activities()->create(['type' => $type, 'description' => $description, 'meta' => $meta ?: null, 'user_id' => $userId ?? auth()->id(), 'created_at' => now()]);
    }
}
