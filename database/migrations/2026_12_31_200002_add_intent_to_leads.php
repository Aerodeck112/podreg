<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the visitor asked for on the public form: send_quote ("Trimite-mi devizul") | modify ("Vreau să modific proiectul"). NULL = not stated. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->string('intent', 30)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex(['intent']);
            $t->dropColumn('intent');
        });
    }
};
