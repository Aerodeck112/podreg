<?php

namespace App\Domain\Import\Models;

use Illuminate\Database\Eloquent\Model;

class ImportSource extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'discovered_via' => 'array',
            'meta' => 'array',
            'in_csv' => 'boolean',
            'fetched_at' => 'datetime',
            'imported_at' => 'datetime',
        ];
    }

    public function entity()
    {
        return $this->morphTo();
    }

    public function addVia(string $via): static
    {
        $list = $this->discovered_via ?? [];
        if (! in_array($via, $list, true) && count($list) < 12) {
            $list[] = $via;
            $this->discovered_via = $list;
        }

        return $this;
    }

    public function mergeMeta(array $data): static
    {
        $this->meta = array_merge($this->meta ?? [], $data);

        return $this;
    }

    public function path(): string
    {
        return (string) (parse_url($this->url, PHP_URL_PATH) ?: '/');
    }
}
