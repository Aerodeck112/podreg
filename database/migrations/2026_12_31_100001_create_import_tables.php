<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jurnalul migrării (modulul Import): surse descoperite, rulări și mesaje. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_sources', function (Blueprint $t) {
            $t->id();
            $t->string('source_key', 190)->unique(); // identificator stabil: "wp:/cale/" | "wpmedia:/wp-content/uploads/..."
            $t->string('url', 1000);
            $t->string('type', 30)->default('page')->index(); // page|media|sitemap|feed|rest|other
            $t->string('locale', 5)->default('ro')->index();
            $t->json('discovered_via')->nullable(); // ["csv","menu","sitemap","rest:pages","link:/x/","mandate","hreflang"]
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->string('content_type', 120)->nullable();
            $t->string('canonical', 1000)->nullable();
            $t->string('redirect_to', 1000)->nullable();
            $t->string('content_hash', 64)->nullable(); // sha256 al răspunsului brut arhivat
            $t->string('extract_hash', 64)->nullable(); // sha256 al conținutului semantic (stabil între cereri)
            $t->string('raw_path', 500)->nullable();    // relativ la storage/app/import
            $t->timestamp('fetched_at')->nullable();
            $t->timestamp('imported_at')->nullable();
            $t->string('state', 20)->default('discovered')->index(); // discovered|fetched|imported|exception|error
            $t->string('exception_reason', 255)->nullable();
            $t->nullableMorphs('entity');
            $t->string('new_path', 500)->nullable();
            $t->unsignedBigInteger('wp_id')->nullable();
            $t->string('wp_type', 40)->nullable();
            $t->string('wp_modified', 40)->nullable();
            $t->boolean('in_csv')->default(false);
            $t->string('csv_price_signal', 120)->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('import_runs', function (Blueprint $t) {
            $t->id();
            $t->string('command', 60)->index();
            $t->json('options')->nullable();
            $t->boolean('dry_run')->default(false);
            $t->string('status', 20)->default('running'); // running|done|failed
            $t->json('stats')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('import_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('import_run_id')->nullable()->constrained('import_runs')->cascadeOnDelete();
            $t->string('level', 10)->default('info')->index(); // info|warning|error
            $t->string('source_key', 190)->nullable()->index();
            $t->string('event', 60)->index();
            $t->text('message')->nullable();
            $t->json('context')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_logs');
        Schema::dropIfExists('import_runs');
        Schema::dropIfExists('import_sources');
    }
};
