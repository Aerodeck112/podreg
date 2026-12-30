<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CRM & Ofertare: nomenclator, șabloane de ofertă, șabloane de contract, contracte, registrul taxei de studiu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_catalog_entries', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('chapter', 120)->nullable();
            $t->text('description');
            $t->string('unit', 30)->nullable();
            $t->bigInteger('unit_price_minor')->default(0);
            $t->char('currency', 3)->default('EUR');
            $t->bigInteger('cost_minor')->nullable(); // internal, authorized roles only
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('offer_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 190);
            $t->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete(); // șablon pe model
            $t->string('type', 20)->default('offer');
            $t->string('locale', 5)->default('ro');
            $t->json('sections')->nullable(); // [{title, body}]
            $t->json('items')->nullable();    // [{chapter, code, description, unit, qty, unit_price_minor, is_optional, cost_minor}]
            $t->json('meta')->nullable();     // transport, assembly, conditions, valid_days...
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('contract_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 190);
            $t->string('locale', 5)->default('ro');
            $t->string('disk', 30)->default('local');
            $t->string('path', 500);
            $t->string('original_name', 255);
            $t->json('variables')->nullable(); // variabile găsite la încărcare
            $t->json('unknown_variables')->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('contracts', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('offer_id')->nullable()->constrained()->nullOnDelete(); // versiunea ACCEPTATĂ
            $t->foreignId('contract_template_id')->nullable()->constrained()->nullOnDelete();
            $t->string('origin', 20)->default('generated'); // generated|received
            $t->string('status', 20)->default('draft')->index(); // draft|generated|signed|cancelled
            $t->char('currency', 3)->default('EUR');
            $t->bigInteger('total_minor')->nullable();
            $t->bigInteger('advance_minor')->nullable();          // avansul contractului
            $t->bigInteger('study_fee_deducted_minor')->default(0); // dedus o singură dată
            $t->json('variables')->nullable();   // valorile folosite la generare
            $t->json('warnings')->nullable();    // variabile lipsă / necunoscute
            $t->string('disk', 30)->default('local');
            $t->string('document_path', 500)->nullable(); // DOCX generat
            $t->string('signed_path', 500)->nullable();   // PDF semnat (privat)
            $t->string('signed_sha256', 64)->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('study_fee_credits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('offer_id')->unique()->constrained()->cascadeOnDelete(); // oferta de studiu tehnico-financiar
            $t->bigInteger('amount_minor');
            $t->char('currency', 3)->default('RON');
            $t->string('status', 20)->default('pending_payment')->index(); // pending_payment|available|applied|needs_review|cancelled
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('paid_verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('payment_note', 255)->nullable();
            $t->foreignId('applied_contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $t->bigInteger('applied_minor')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('review_note')->nullable();
            $t->json('journal')->nullable(); // [{at, by, event, note}]
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['study_fee_credits', 'contracts', 'contract_templates', 'offer_templates', 'offer_catalog_entries'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
