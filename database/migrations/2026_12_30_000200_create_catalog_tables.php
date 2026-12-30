<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog + CMS. Translatable columns are JSON keyed by locale: {"ro": "...", "en": "..."}.
 * Unknown spec values stay NULL (never guessed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 30)->default('public');
            $t->string('path', 500);
            $t->string('original_name', 255)->nullable();
            $t->string('kind', 20)->default('image')->index(); // image|video|pdf|plan|document
            $t->string('mime', 120)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->string('sha256', 64)->nullable()->index();
            $t->json('alt')->nullable();      // translatable
            $t->json('caption')->nullable();  // translatable
            $t->decimal('focal_x', 5, 4)->nullable(); // 0..1
            $t->decimal('focal_y', 5, 4)->nullable();
            $t->json('variants')->nullable(); // {"480": "path", "960": "path", ...} + webp
            $t->foreignId('poster_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->json('subtitles')->nullable();
            $t->string('source_url', 1000)->nullable();
            $t->string('source_key', 190)->nullable()->unique(); // stable import id
            $t->string('rights_note', 255)->nullable();
            $t->boolean('is_authentic')->default(true); // never stock / AI renders
            $t->timestamps();
        });

        Schema::create('mediables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $t->morphs('mediable');
            $t->string('collection', 40)->default('gallery'); // hero|gallery|exterior|interior|plan|video|document
            $t->unsignedInteger('position')->default(0);
            $t->json('meta')->nullable(); // plan hotspots etc.
            $t->index(['mediable_type', 'mediable_id', 'collection', 'position'], 'mediables_lookup');
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('code', 60)->unique();
            $t->json('slug');   // translatable, ro keeps legacy slug
            $t->json('title');
            $t->json('summary')->nullable();
            $t->json('blocks')->nullable();
            $t->json('seo')->nullable();
            $t->string('template', 40)->default('category');
            $t->unsignedInteger('position')->default(0);
            $t->string('status', 20)->default('draft')->index(); // draft|published|archived
            $t->json('published_locales')->nullable();
            $t->string('source_key', 190)->nullable()->unique();
            $t->timestamps();
        });

        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique(); // kit_automontaj_exw | finished_delivered ...
            $t->json('title');
            $t->json('summary')->nullable();
            $t->json('includes')->nullable();   // translatable lists
            $t->json('excludes')->nullable();
            $t->json('conditions')->nullable();
            $t->string('delivery_terms', 120)->nullable(); // "EXW Răstolița"
            $t->timestamps();
        });

        Schema::create('catalog_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 80)->unique();
            // construction type is independent from delivery stage
            $t->string('construction_type', 30)->index(); // App\Enums\ConstructionType
            $t->string('delivery_stage', 30)->index();    // App\Enums\DeliveryStage: kit|executed_project|finished_product
            $t->string('template', 40)->default('premium_project');
            $t->json('slug');
            $t->string('path_ro', 300)->nullable()->index(); // full legacy-compatible public path, e.g. cabane-case-lemn/poiana-marului
            $t->json('title');
            $t->json('summary')->nullable();
            $t->json('description')->nullable(); // sanitized html per locale
            $t->json('blocks')->nullable();
            $t->json('seo')->nullable();
            // specs — NULL = unknown
            $t->decimal('area_useful_m2', 8, 2)->nullable();
            $t->decimal('area_built_m2', 8, 2)->nullable();
            $t->decimal('area_gross_m2', 8, 2)->nullable();   // desfășurată
            $t->decimal('area_terrace_m2', 8, 2)->nullable();
            $t->boolean('terrace_is_optional')->nullable();
            $t->unsignedTinyInteger('levels')->nullable();
            $t->unsignedTinyInteger('rooms')->nullable();
            $t->string('dimensions', 120)->nullable();
            $t->string('wood_species', 120)->nullable();
            $t->string('wood_sections', 190)->nullable();
            $t->json('walls')->nullable();
            $t->json('insulation')->nullable();
            $t->json('joinery')->nullable();
            $t->json('finishes')->nullable();
            $t->json('destination')->nullable();
            $t->unsignedSmallInteger('project_year')->nullable();
            $t->string('project_country', 2)->nullable()->index();
            $t->string('project_location', 190)->nullable();
            $t->boolean('location_verified')->default(false);
            $t->decimal('lat', 9, 6)->nullable();
            $t->decimal('lng', 9, 6)->nullable();
            $t->json('includes')->nullable();
            $t->json('excludes')->nullable();
            $t->json('conditions')->nullable();
            $t->json('delivery')->nullable();
            $t->json('spec_sources')->nullable(); // {"area_built_m2": {"source": "...", "checked_at": "..."}}
            // commerce behaviour
            $t->string('price_display', 20)->default('none'); // public|email_only|none
            $t->boolean('configurator_enabled')->default(false);
            $t->string('sku', 60)->nullable()->unique(); // only finished products; never copied on duplicate
            $t->boolean('is_featured')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->string('status', 20)->default('draft')->index();
            $t->json('published_locales')->nullable();
            $t->timestamp('publish_at')->nullable();
            $t->timestamp('unpublish_at')->nullable();
            $t->string('source_key', 190)->nullable()->unique();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('item_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('catalog_item_id')->nullable()->constrained()->cascadeOnDelete(); // null = global
            $t->string('code', 80);
            $t->json('title');
            $t->json('description')->nullable();
            $t->string('kind', 20)->default('optional'); // included|optional|quote_required
            $t->boolean('is_structural')->default(false); // structural change => always "Necesită ofertă"
            $t->string('group', 60)->nullable();
            $t->json('incompatible_with')->nullable(); // option codes
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['catalog_item_id', 'code']);
        });

        Schema::create('prices', function (Blueprint $t) {
            $t->id();
            $t->morphs('priceable'); // CatalogItem | ItemOption | (shop) Sku
            $t->string('kind', 20)->default('base'); // base|option
            $t->bigInteger('amount_minor')->nullable(); // NULL when ambiguous / unknown
            $t->char('currency', 3);
            $t->string('basis', 20)->default('fixed'); // fixed|per_sqm|per_unit
            $t->string('vat_mode', 10)->default('unknown'); // included|excluded|unknown
            $t->unsignedInteger('vat_rate_bp')->nullable(); // basis points, e.g. 2100 = 21%
            $t->boolean('is_from')->default(false); // "de la"
            $t->boolean('is_public')->default(false);
            $t->string('delivery_terms', 120)->nullable();
            $t->json('conditions')->nullable();
            $t->date('valid_from')->nullable();
            $t->date('valid_until')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->string('approval_status', 20)->default('draft')->index(); // draft|approved|retired
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('raw_source_value', 120)->nullable(); // e.g. "44,875 EUR" exactly as found
            $t->string('ambiguity', 255)->nullable(); // non-null blocks automatic calculation
            $t->string('source', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('code', 80)->unique();
            $t->string('template', 40)->default('free'); // free|case_study|article|campaign|country|form|legal|home
            $t->json('slug');
            $t->json('title');
            $t->json('summary')->nullable();
            $t->json('blocks')->nullable();
            $t->json('seo')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->json('published_locales')->nullable();
            $t->timestamp('publish_at')->nullable();
            $t->string('source_key', 190)->nullable()->unique();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('menu_items', function (Blueprint $t) {
            $t->id();
            $t->string('menu', 40)->index(); // main|footer|legal
            $t->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $t->json('label');
            $t->json('url')->nullable(); // per-locale path, or
            $t->nullableMorphs('linkable');
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('faqs', function (Blueprint $t) {
            $t->id();
            $t->nullableMorphs('subject');
            $t->json('question');
            $t->json('answer');
            $t->string('topic', 60)->nullable()->index();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('approved_for_ai')->default(false);
            $t->timestamps();
        });

        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('author_name', 160);
            $t->json('body');
            $t->string('source_url', 1000)->nullable(); // authentic source required to publish
            $t->date('reviewed_on')->nullable();
            $t->boolean('is_approved')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['reviews', 'faqs', 'menu_items', 'pages', 'prices', 'item_options', 'catalog_items', 'packages', 'categories', 'mediables', 'media'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
