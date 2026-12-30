<?php

namespace App\Domain\Import\Models;

use Illuminate\Database\Eloquent\Model;

class ImportLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }
}
