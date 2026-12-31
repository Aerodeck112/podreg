<?php

namespace App\Models\Chat;

use Illuminate\Database\Eloquent\Model;

/** O bucată de text PUBLICAT, cu titlul și URL-ul paginii sursă. Se reconstruiește din conținut; nu se editează de mână. */
class KnowledgeChunk extends Model
{
    protected $guarded = ['id'];

    public function terms()
    {
        return $this->hasMany(KnowledgeTerm::class, 'chunk_id');
    }
}
