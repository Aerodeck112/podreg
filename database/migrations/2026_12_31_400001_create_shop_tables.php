<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Magazin & logistică (Tiny House 22 m²). Toate sumele sunt în unități minore + monedă.
 * NULL = necunoscut / neconfirmat (nu se inventează valori).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skus', function (Blueprint $t) {
            $t->id();
            $t->foreignId('catalog_item_id')->unique()->constrained()->cascadeOnDelete(); // delivery_stage = finished_product
            $t->string('code', 60)->unique();
            $t->string('status', 20)->default('draft')->index(); // draft|active|paused
            $t->boolean('info_campaign_enabled')->default(false); // campanie informativă, fără încasare
            $t->json('published_locales')->nullable();
            $t->json('content')->nullable(); // fișa de prezentare pe limbi; secțiunile goale nu se afișează
            $t->unsignedInteger('stock_qty')->nullable(); // unități disponibile acum; NULL = neconfirmat
            $t->string('capacity_note', 255)->nullable();
            $t->unsignedInteger('capacity_per_month')->nullable();
            $t->string('deposit_type', 20)->nullable(); // fixed|percent|none(doar integral)
            $t->bigInteger('deposit_fixed_minor')->nullable(); // în moneda de plată
            $t->unsignedInteger('deposit_percent_bp')->nullable();
            $t->boolean('allow_full_payment')->default(true);
            $t->char('payment_currency', 3)->nullable(); // NULL = moneda prețului
            $t->unsignedInteger('reservation_hours')->nullable();
            $t->boolean('conditional_reservation_enabled')->default(false);
            $t->boolean('proforma_enabled')->default(false); // necesită șablon aprobat
            $t->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('activated_at')->nullable();
            $t->timestamps();
        });

        Schema::create('sku_checklist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $t->string('key', 60);
            $t->string('group', 20); // presentation|commercial
            $t->boolean('is_required')->default(true);
            $t->unsignedInteger('position')->default(0);
            $t->text('value_note')->nullable(); // ce s-a completat / unde e documentul
            $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('validated_at')->nullable();
            $t->timestamps();
            $t->unique(['sku_id', 'key']);
        });

        Schema::create('delivery_zones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sku_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->char('country', 2)->index();
            $t->string('postal_prefix', 12)->nullable(); // cel mai specific prefix câștigă; NULL = toată țara
            $t->bigInteger('transport_minor')->nullable(); // NULL = necesită cotare
            $t->bigInteger('crane_minor')->nullable();
            $t->bigInteger('assembly_minor')->nullable();
            $t->boolean('crane_required')->default(true);
            $t->boolean('assembly_required')->default(true);
            $t->char('currency', 3)->nullable();
            $t->string('vat_mode', 10)->default('unknown');
            $t->unsignedInteger('vat_rate_bp')->nullable();
            $t->boolean('is_served')->default(true); // false = în afara zonei de livrare
            $t->boolean('is_active')->default(false);
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('terms_versions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->default('shop_terms'); // shop_terms|conditional_reservation
            $t->unsignedInteger('version');
            $t->string('locale', 5)->default('ro');
            $t->string('title', 190);
            $t->longText('body');
            $t->string('body_sha256', 64);
            $t->string('status', 20)->default('draft')->index(); // draft|approved|retired
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->unique(['code', 'locale', 'version']);
        });

        Schema::create('bank_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('replaces_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $t->string('beneficiary', 190);
            $t->string('bank_name', 190);
            $t->string('iban', 40);
            $t->string('swift', 20)->nullable();
            $t->char('currency', 3);
            $t->boolean('is_active')->default(false)->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('retired_at')->nullable();
            $t->timestamps();
        });

        Schema::create('fx_rules', function (Blueprint $t) {
            $t->id();
            $t->char('from_currency', 3);
            $t->char('to_currency', 3);
            $t->string('rate', 24); // zecimal exact, 1 from = rate to
            $t->string('source', 190); // ex. curs BNR din data …
            $t->date('rate_date');
            $t->timestamp('valid_from');
            $t->timestamp('valid_until');
            $t->string('status', 20)->default('draft'); // draft|approved|retired
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('carts', function (Blueprint $t) {
            $t->id();
            $t->string('token_hash', 64)->unique();
            $t->string('status', 20)->default('open')->index(); // open|awaiting_logistics|converted|abandoned
            $t->string('locale', 5)->default('ro');
            $t->string('ab_variant', 20)->nullable();
            $t->json('utm')->nullable();
            $t->unsignedBigInteger('delivery_check_id')->nullable();
            $t->string('resume_token_hash', 64)->nullable()->unique();
            $t->timestamp('resume_expires_at')->nullable();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete(); // doar după o cerere explicită
            $t->timestamp('last_activity_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('qty')->default(1);
            $t->string('price_hash', 64)->nullable(); // prețul văzut la adăugare
            $t->timestamps();
            $t->unique(['cart_id', 'sku_id']);
        });

        Schema::create('delivery_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cart_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $t->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $t->char('country', 2);
            $t->string('locality', 190)->nullable();
            $t->string('postal_code', 12)->nullable();
            $t->string('access', 20); // ok|limited|unknown
            $t->string('ground', 20); // ready|not_ready|unknown
            $t->string('result', 20)->index(); // known|needs_quote|not_served
            $t->json('reasons')->nullable();
            // costuri (din zonă sau din cotația manuală)
            $t->bigInteger('transport_minor')->nullable();
            $t->bigInteger('crane_minor')->nullable();
            $t->bigInteger('assembly_minor')->nullable();
            $t->char('currency', 3)->nullable();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('quoted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('quoted_at')->nullable();
            $t->date('quote_valid_until')->nullable();
            $t->string('quote_note', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('number', 40)->unique();
            $t->string('access_token_hash', 64)->unique();
            $t->unsignedInteger('token_version')->default(1);
            $t->foreignId('sku_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('qty')->default(1);
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cart_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('delivery_check_id')->nullable()->constrained()->nullOnDelete();
            $t->string('customer_type', 20); // person|company
            $t->json('customer');  // nume, e-mail, telefon, firmă, CUI, nr. reg.
            $t->json('billing');
            $t->json('site');      // amplasament
            $t->string('locale', 5)->default('ro');
            // sume
            $t->char('price_currency', 3);
            $t->bigInteger('total_price_minor'); // brut, în moneda prețului
            $t->char('currency', 3);             // moneda de plată
            $t->bigInteger('total_minor');       // brut, în moneda de plată
            $t->bigInteger('deposit_minor');     // suma de virat acum
            $t->bigInteger('paid_minor')->default(0); // doar încasări confirmate din extras
            $t->string('payment_choice', 20);    // deposit|full
            // snapshot-uri imuabile
            $t->json('product_snapshot');
            $t->json('price_snapshot');
            $t->json('delivery_snapshot');
            $t->json('terms_snapshot');
            $t->json('bank_snapshot');
            $t->json('fx_snapshot')->nullable();
            $t->foreignId('terms_version_id')->constrained('terms_versions')->restrictOnDelete();
            $t->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $t->string('payment_reference', 40); // referința obligatorie pe ordinul de plată
            $t->string('financial_status', 20)->default('awaiting_payment')->index();
            $t->string('fulfillment_status', 30)->default('reserved')->index();
            $t->timestamp('reserved_until')->nullable()->index();
            $t->string('ab_variant', 20)->nullable();
            $t->json('utm')->nullable();
            $t->string('idempotency_key', 80)->nullable()->unique();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 255)->nullable();
            $t->timestamps();
        });

        Schema::create('order_installments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position');
            $t->string('kind', 20); // deposit|balance|full
            $t->bigInteger('amount_minor');
            $t->char('currency', 3);
            $t->timestamp('due_at')->nullable(); // NULL = conform termenilor / programării
            $t->bigInteger('paid_minor')->default(0);
            $t->string('status', 20)->default('due'); // due|partial|paid
            $t->timestamps();
            $t->unique(['order_id', 'position']);
        });

        Schema::create('stock_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('qty');
            $t->string('status', 20)->default('active')->index(); // active|converted|expired|released
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamp('released_at')->nullable();
            $t->string('release_reason', 60)->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('type', 20)->default('payment'); // payment|refund|reversal
            $t->bigInteger('amount_minor'); // întotdeauna pozitiv; semnul vine din tip
            $t->char('currency', 3);
            $t->date('booked_on'); // data din extras
            $t->string('bank_reference', 120)->unique(); // referința tranzacției din extras — o tranzacție se înregistrează o singură dată
            $t->foreignId('reverses_payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $t->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $t->string('note', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('payment_proofs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('disk', 30)->default('local');
            $t->string('path', 500);
            $t->string('original_name', 255);
            $t->string('mime_type', 120)->nullable();
            $t->unsignedBigInteger('file_size')->default(0);
            $t->string('sha256', 64)->nullable();
            $t->string('status', 20)->default('pending'); // pending|reviewed
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('payment_exceptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 40); // late_payment|overpayment|other
            $t->string('status', 20)->default('open')->index(); // open|resolved
            $t->string('resolution', 40)->nullable(); // stock_reassigned|refund_due|other
            $t->text('note')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('shop_campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->foreignId('sku_id')->constrained()->cascadeOnDelete();
            $t->boolean('is_enabled')->default(false);
            $t->timestamp('starts_at')->nullable(); // UTC în DB; editare în Europe/Bucharest
            $t->timestamp('ends_at')->nullable();
            $t->json('locales')->nullable();   // [] = toate limbile publicate ale SKU-ului
            $t->json('pages')->nullable();     // tipare de cale, ex. ["/", "cabane-case-lemn/*"]; [] = toate
            $t->json('sources')->nullable();   // utm_source permise; [] = toate
            $t->string('device', 10)->default('all'); // all|mobile|desktop
            $t->boolean('show_home_card')->default(true);
            $t->boolean('show_mobile_cta')->default(true);
            $t->boolean('show_popup')->default(true);
            $t->boolean('ab_test_enabled')->default(false); // pop-up vs. card simplu
            $t->json('texts')->nullable();     // titlu/beneficiu verificat pe limbi
            $t->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('shop_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('event_id')->unique(); // același ID în GA4/Meta pentru deduplicare
            $t->string('name', 40)->index(); // delivery_check|add_to_cart|begin_checkout|order_placed|deposit_verified|…
            $t->foreignId('sku_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cart_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ab_variant', 20)->nullable()->index();
            $t->string('locale', 5)->nullable();
            $t->char('country', 2)->nullable();
            $t->string('utm_source', 190)->nullable();
            $t->bigInteger('value_minor')->nullable();
            $t->char('currency', 3)->nullable();
            $t->boolean('is_revenue')->default(false); // true doar pentru încasări confirmate
            $t->json('meta')->nullable(); // fără date personale
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['shop_events', 'shop_campaigns', 'payment_exceptions', 'payment_proofs', 'payments', 'stock_reservations', 'order_installments', 'orders', 'delivery_checks', 'cart_items', 'carts', 'fx_rules', 'bank_accounts', 'terms_versions', 'delivery_zones', 'sku_checklist_items', 'skus'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
