<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Asistent AI: index local de cunoștințe (index inversat portabil SQLite/MySQL), conversații, întrebări fără răspuns, consum. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_chunks', function (Blueprint $t) {
            $t->id();
            $t->string('locale', 5);
            $t->string('source_type', 20);            // item|page|category|faq|sku
            $t->unsignedBigInteger('source_id');
            $t->unsignedBigInteger('catalog_item_id')->nullable()->index(); // contextul modelului
            $t->string('kind', 20)->default('text');  // overview|package|text|faq
            $t->string('title', 300);
            $t->string('url', 600)->nullable();       // pagina sursă (cale relativă cu prefix de limbă)
            $t->text('body');
            $t->unsignedInteger('length')->default(0); // număr de termeni
            $t->timestamps();
            $t->index(['source_type', 'source_id']);
            $t->index('locale');
        });

        Schema::create('knowledge_terms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chunk_id')->constrained('knowledge_chunks')->cascadeOnDelete();
            $t->string('locale', 5);
            $t->string('term', 48);
            $t->unsignedSmallInteger('tf');
            $t->index(['locale', 'term']);
        });

        Schema::create('knowledge_dirty', function (Blueprint $t) {
            $t->id();
            $t->string('source_type', 20);
            $t->unsignedBigInteger('source_id');
            $t->timestamp('created_at')->nullable();
            $t->unique(['source_type', 'source_id']);
        });

        Schema::create('chat_conversations', function (Blueprint $t) {
            $t->id();
            $t->char('token_hash', 64)->unique();     // tokenul anonim stă doar în browser
            $t->string('locale', 5);
            $t->unsignedBigInteger('catalog_item_id')->nullable();
            $t->string('page_path', 600)->nullable();
            $t->text('state')->nullable();            // criptat: date de contact spuse în conversație, etapa transferului
            $t->unsignedBigInteger('lead_id')->nullable()->index();
            $t->unsignedInteger('user_messages')->default(0);
            $t->unsignedInteger('unanswered')->default(0);
            $t->unsignedInteger('tokens_in')->default(0);
            $t->unsignedInteger('tokens_out')->default(0);
            $t->unsignedBigInteger('cost_micro')->default(0); // milionimi de USD
            $t->timestamp('escalated_at')->nullable();
            $t->timestamp('last_activity_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $t->string('role', 10);                   // user|assistant
            $t->text('body');                         // criptat
            $t->string('intent', 30)->nullable();
            $t->string('provider', 20)->nullable();
            $t->boolean('answered')->nullable();
            $t->json('sources')->nullable();
            $t->json('flags')->nullable();
            $t->unsignedInteger('tokens_in')->default(0);
            $t->unsignedInteger('tokens_out')->default(0);
            $t->unsignedBigInteger('cost_micro')->default(0);
            $t->timestamps();
        });

        Schema::create('chat_unanswered', function (Blueprint $t) {
            $t->id();
            $t->string('locale', 5);
            $t->char('hash', 40);
            $t->string('question', 500);              // fără e-mail/telefon (mascate înainte de salvare)
            $t->unsignedBigInteger('catalog_item_id')->nullable();
            $t->string('reason', 30)->default('no_source');
            $t->unsignedInteger('times')->default(1);
            $t->timestamp('last_asked_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->unique(['locale', 'hash']);
        });

        Schema::create('chat_usage', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->string('provider', 20);
            $t->unsignedInteger('requests')->default(0);
            $t->unsignedInteger('failures')->default(0);
            $t->unsignedBigInteger('tokens_in')->default(0);
            $t->unsignedBigInteger('tokens_out')->default(0);
            $t->unsignedBigInteger('cost_micro')->default(0);
            $t->timestamps();
            $t->unique(['day', 'provider']);
        });
    }

    public function down(): void
    {
        foreach (['chat_usage', 'chat_unanswered', 'chat_messages', 'chat_conversations', 'knowledge_dirty', 'knowledge_terms', 'knowledge_chunks'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
