<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jurnalul actualizărilor (Admin → Actualizări). Oglindit și în fișiere: storage/app/updates/runs/<uuid>.json
        Schema::create('update_runs', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('from_version', 40)->nullable();
            $t->string('to_version', 40)->nullable();
            $t->string('status', 30)->index(); // running|succeeded|rejected|failed|rolled_back|rollback_failed
            $t->string('db_outcome', 30)->nullable(); // untouched|restored|kept_recent_activity|restore_failed
            $t->string('package_name', 190)->nullable();
            $t->string('package_sha256', 64)->nullable();
            $t->string('reject_reason', 60)->nullable();
            $t->text('error')->nullable();
            $t->json('steps')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('update_runs');
    }
};
