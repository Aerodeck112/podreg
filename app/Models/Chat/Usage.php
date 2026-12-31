<?php

namespace App\Models\Chat;

use Illuminate\Database\Eloquent\Model;

class Usage extends Model
{
    protected $table = 'chat_usage';

    protected $guarded = ['id'];

    // `day` rămâne text „Y-m-d” (fără cast), ca egalitatea să fie identică pe SQLite și MySQL
}
