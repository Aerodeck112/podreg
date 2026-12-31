<?php

namespace App\Models\Chat;

use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Model;

/** Întrebare la care asistentul nu a avut sursă. Textul este salvat fără e-mail/telefon. */
class Unanswered extends Model
{
    protected $table = 'chat_unanswered';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_asked_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function item()
    {
        return $this->belongsTo(CatalogItem::class, 'catalog_item_id');
    }
}
