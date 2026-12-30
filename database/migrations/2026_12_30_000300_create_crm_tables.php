<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('kind', 20); // model|generic|sku
            $t->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $t->json('input');     // ids + quantities exactly as recalculated server-side
            $t->json('snapshot');  // full internal breakdown (may contain private rate — never expose)
            $t->json('public_snapshot')->nullable(); // what the visitor was allowed to see
            $t->bigInteger('total_minor')->nullable();
            $t->char('currency', 3)->nullable();
            $t->string('vat_mode', 10)->default('unknown');
            $t->string('visibility', 20)->default('public'); // public|email_only
            $t->boolean('requires_offer')->default(false);
            $t->string('price_hash', 64)->nullable(); // detects price change => reconfirm
            $t->string('locale', 5)->default('ro');
            $t->timestamps();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20)->default('person'); // person|company
            $t->string('name', 190);
            $t->string('email', 190)->nullable();
            $t->string('email_normalized', 190)->nullable()->index();
            $t->string('phone', 80)->nullable();
            $t->string('phone_normalized', 40)->nullable()->index();
            $t->string('preferred_channel', 20)->nullable(); // phone|email|whatsapp
            $t->string('locality', 190)->nullable();
            $t->string('country', 2)->nullable();
            $t->string('locale', 5)->default('ro');
            $t->string('company_name', 190)->nullable();
            $t->string('company_tax_id', 60)->nullable();
            $t->string('company_reg_no', 60)->nullable();
            $t->json('billing_address')->nullable();
            $t->timestamp('marketing_consent_at')->nullable();
            $t->timestamp('marketing_consent_revoked_at')->nullable();
            $t->timestamp('anonymized_at')->nullable();
            $t->timestamps();
        });

        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 40)->unique();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->string('source', 60)->default('manual')->index(); // contact|model_form|configurator|chat|checkout|logistics|manual|legacy_api
            $t->string('status', 30)->default('new')->index(); // App\Enums\LeadStatus
            $t->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            // snapshot of submitted identity (history survives contact merges)
            $t->string('name', 190);
            $t->string('phone', 80)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('location', 190)->nullable();
            $t->string('country', 2)->nullable();
            $t->string('preferred_channel', 20)->nullable();
            $t->decimal('sqm', 10, 2)->nullable();
            $t->string('project_stage', 40)->nullable(); // App\Enums\ProjectStage or legacy free text
            $t->unsignedTinyInteger('levels')->nullable();
            $t->string('structure_type', 60)->nullable();
            $t->text('message')->nullable();
            $t->bigInteger('budget_min_minor')->nullable();
            $t->bigInteger('budget_max_minor')->nullable();
            $t->char('budget_currency', 3)->nullable();
            $t->boolean('budget_unknown')->default(false);
            $t->string('timeline', 30)->nullable(); // under_90_days|3_6_months|6_12_months|later|unknown
            $t->string('land_status', 30)->nullable(); // confirmed|searching|none|unknown
            $t->text('access_notes')->nullable();
            $t->json('utilities')->nullable();
            $t->boolean('wants_call')->default(false);
            $t->bigInteger('estimate_total_minor')->nullable();
            $t->char('estimate_currency', 3)->nullable();
            $t->smallInteger('score')->nullable();
            $t->json('score_breakdown')->nullable();
            $t->string('priority', 20)->default('normal')->index(); // priority|normal|explore
            $t->string('priority_override', 20)->nullable();
            $t->boolean('needs_human')->default(false);
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('next_action', 255)->nullable();
            $t->timestamp('next_action_at')->nullable();
            $t->string('lost_reason', 120)->nullable();
            $t->string('quarantine', 20)->nullable()->index(); // spam_suspected|null
            $t->string('locale', 5)->default('ro');
            $t->string('page_url', 1000)->nullable();
            $t->json('utm')->nullable();
            $t->json('consents')->nullable(); // {"privacy": {"at": "...", "version": "..."}, "marketing": null}
            $t->string('idempotency_key', 80)->nullable()->unique();
            $t->timestamp('first_response_at')->nullable();
            $t->string('legacy_source', 40)->nullable();
            $t->unsignedBigInteger('legacy_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['legacy_source', 'legacy_id']);
            $t->index('created_at');
        });

        Schema::create('lead_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('note');
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 190);
            $t->string('type', 30)->default('todo'); // todo|call|follow_up|verify_payment
            $t->timestamp('due_at')->nullable()->index();
            $t->string('status', 10)->default('open')->index(); // open|done
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
        });

        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 60)->index();
            $t->text('description');
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('lead_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 30)->default('attachment'); // attachment|plan|contract|signed_contract|offer_pdf|import
            $t->string('original_name', 255);
            $t->string('disk', 30)->default('local'); // private disk
            $t->string('path', 500);
            $t->string('mime_type', 120)->nullable();
            $t->unsignedBigInteger('file_size')->default(0);
            $t->string('sha256', 64)->nullable();
            $t->timestamps();
        });

        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('number', 40)->index(); // same number across versions
            $t->unsignedInteger('version_no')->default(1);
            $t->foreignId('parent_offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $t->string('type', 20)->default('offer'); // offer|technical_study|quick_quote
            $t->string('status', 20)->default('draft')->index(); // draft|sent|accepted|rejected|expired|superseded
            $t->string('title', 255);
            $t->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $t->char('currency', 3)->default('EUR');
            $t->string('vat_mode', 10)->default('excluded');
            $t->unsignedInteger('vat_rate_bp')->nullable();
            $t->bigInteger('subtotal_minor')->default(0);
            $t->bigInteger('discount_minor')->default(0);
            $t->bigInteger('vat_minor')->default(0);
            $t->bigInteger('total_minor')->default(0);
            $t->string('locale', 5)->default('ro');
            $t->text('notes')->nullable();
            $t->date('valid_until')->nullable();
            $t->json('meta')->nullable(); // transport, assembly, delivery terms, annexes
            $t->json('snapshot')->nullable(); // frozen at send
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('locked_at')->nullable(); // immutable once sent
            $t->string('public_token_hash', 64)->nullable()->unique();
            $t->timestamp('public_token_expires_at')->nullable();
            $t->timestamp('public_token_revoked_at')->nullable();
            $t->string('client_response', 30)->nullable(); // interested|changes_requested
            $t->text('client_response_note')->nullable();
            $t->timestamp('client_responded_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('legacy_source', 40)->nullable();
            $t->unsignedBigInteger('legacy_id')->nullable();
            $t->timestamps();
            $t->unique(['number', 'version_no']);
            $t->unique(['legacy_source', 'legacy_id']);
        });

        Schema::create('offer_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position')->default(1);
            $t->string('title', 255);
            $t->longText('body')->nullable();
            $t->unsignedBigInteger('legacy_id')->nullable();
            $t->timestamps();
        });

        Schema::create('offer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position')->default(1);
            $t->string('chapter', 120)->nullable(); // was offer_item_meta.category
            $t->string('code', 40)->nullable();
            $t->text('description');
            $t->string('unit', 30)->nullable();
            $t->decimal('qty', 14, 3)->default(1);
            $t->bigInteger('unit_price_minor')->default(0);
            $t->bigInteger('line_total_minor')->default(0);
            $t->boolean('is_optional')->default(false);
            $t->boolean('is_selected')->default(true); // optional items count only when selected
            $t->bigInteger('cost_minor')->nullable(); // internal, authorized roles only
            $t->unsignedBigInteger('legacy_id')->nullable();
            $t->timestamps();
        });

        Schema::create('outbox_messages', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('type', 80)->index(); // e.g. lead.client_confirmation
            $t->string('channel', 20)->default('mail');
            $t->string('recipient', 190);
            $t->string('locale', 5)->default('ro');
            $t->json('payload');
            $t->nullableMorphs('related');
            $t->string('status', 20)->default('pending')->index(); // pending|sending|sent|failed|dead|cancelled
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable()->index();
            $t->text('last_error')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('idempotency_key', 120)->unique();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['outbox_messages', 'offer_items', 'offer_sections', 'offers', 'lead_documents', 'activities', 'tasks', 'lead_notes', 'leads', 'contacts', 'quotes'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
