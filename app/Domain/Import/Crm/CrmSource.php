<?php

namespace App\Domain\Import\Crm;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sursa datelor CRM v0.3.1: dump SQL parsat sau conexiune DB secundară (doar citire). */
class CrmSource
{
    private function __construct(private ?SqlDumpParser $dump = null, private ?string $connection = null) {}

    public static function dump(string $file, ?string $schema = null): self
    {
        return new self(SqlDumpParser::fromFile($file, $schema ?? database_path('fixtures/legacy/schema-v031.sql')));
    }

    public static function connection(string $name): self
    {
        return new self(null, $name);
    }

    /** @return array<int,array<string,mixed>> rânduri ordonate după id */
    public function rows(string $table): array
    {
        if ($this->dump) {
            $rows = $this->dump->rows($table);
        } else {
            if (! Schema::connection($this->connection)->hasTable($table)) {
                return [];
            }
            $rows = DB::connection($this->connection)->table($table)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }
        usort($rows, fn ($a, $b) => (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));

        return $rows;
    }

    public function describe(): string
    {
        return $this->dump ? 'dump SQL' : 'conexiune DB „'.$this->connection.'”';
    }
}
