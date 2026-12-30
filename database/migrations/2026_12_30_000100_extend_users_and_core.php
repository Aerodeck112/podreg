<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 30)->default('sales')->index(); // App\Enums\Role
            $t->boolean('is_active')->default(true);
            $t->string('locale', 5)->default('ro');
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->string('legacy_source', 40)->nullable();
            $t->unsignedBigInteger('legacy_id')->nullable();
            $t->boolean('must_reset_password')->default(false);
            $t->unique(['legacy_source', 'legacy_id']);
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key', 190)->unique();
            $t->json('value')->nullable();
            $t->string('group', 60)->default('general')->index();
            $t->boolean('is_secret')->default(false);
            $t->timestamps();
        });

        Schema::create('sequences', function (Blueprint $t) {
            $t->string('name', 60);
            $t->unsignedSmallInteger('year');
            $t->unsignedBigInteger('value')->default(0);
            $t->primary(['name', 'year']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 120)->index();
            $t->nullableMorphs('subject');
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('revisions', function (Blueprint $t) {
            $t->id();
            $t->morphs('revisable');
            $t->string('kind', 20)->default('manual'); // original|manual|autosave|editorial_proposal|restore
            $t->string('status', 20)->default('applied'); // applied|pending_review|rejected
            $t->json('data');
            $t->string('note', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('from_path', 500)->unique();
            $t->string('to_path', 500)->nullable(); // null => 410
            $t->unsignedSmallInteger('status')->default(301); // 301|410
            $t->string('note', 255)->nullable();
            $t->unsignedBigInteger('hits')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('legacy_id_maps', function (Blueprint $t) {
            $t->id();
            $t->string('system', 40); // crm_v031 | wordpress
            $t->string('legacy_table', 60);
            $t->string('legacy_id', 190);
            $t->morphs('model');
            $t->string('source_hash', 64)->nullable(); // hash of legacy row at last import
            $t->string('local_hash', 64)->nullable();  // hash of imported payload as written locally (detect local edits)
            $t->timestamps();
            $t->unique(['system', 'legacy_table', 'legacy_id']);
        });
    }

    public function down(): void
    {
        foreach (['legacy_id_maps', 'redirects', 'revisions', 'audit_logs', 'sequences', 'settings'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
