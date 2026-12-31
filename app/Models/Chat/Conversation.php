<?php

namespace App\Models\Chat;

use App\Models\CatalogItem;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Model;

/** Conversație anonimă (token în browser, păstrat aici doar ca amprentă). `state` este criptat. */
class Conversation extends Model
{
    protected $table = 'chat_conversations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'state' => 'encrypted:array',
            'escalated_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function messages()
    {
        return $this->hasMany(Message::class, 'conversation_id')->orderBy('id');
    }

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function stateGet(string $key, mixed $default = null): mixed
    {
        return data_get($this->state ?? [], $key, $default);
    }

    public function statePut(string $key, mixed $value): static
    {
        $s = $this->state ?? [];
        data_set($s, $key, $value);
        $this->state = $s;

        return $this;
    }
}
