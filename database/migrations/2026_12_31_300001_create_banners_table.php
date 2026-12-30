<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CMS: site banners (announcement bar / home / campaign), translatable, schedulable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $t) {
            $t->id();
            $t->string('placement', 30)->default('top_bar')->index(); // top_bar|home|category|model
            $t->json('title');
            $t->json('text')->nullable();
            $t->json('link_label')->nullable();
            $t->json('link_url')->nullable(); // per-locale path or URL
            $t->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->string('style', 20)->default('info'); // info|accent|campaign
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(false);
            $t->json('published_locales')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
