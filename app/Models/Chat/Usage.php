<?php

namespace App\Models\Chat;

use Illuminate\Database\Eloquent\Model;

class Usage extends Model
{
    protected $table = 'chat_usage';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }
}
