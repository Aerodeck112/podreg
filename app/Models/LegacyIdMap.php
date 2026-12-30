<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyIdMap extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
        ];
    }

    public function model()
    {
        return $this->morphTo();
    }
}
