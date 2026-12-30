<?php

namespace App\Domain\Ops\Updater;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UpdateRun extends Model
{
    protected $table = 'update_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'running' => 'În curs',
            'succeeded' => 'Reușită',
            'rejected' => 'Pachet respins',
            'failed' => 'Eșuată (fără modificări)',
            'rolled_back' => 'Eșuată — revenire automată',
            'rollback_failed' => 'Revenire eșuată — intervenție manuală',
            default => (string) $this->status,
        };
    }
}
