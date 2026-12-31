<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quotes prepared automatically for "Trimite-mi devizul" are never sent without a person: they wait in
 * approval_status = pending until someone presses „Aprob trimiterea" (approved) or „Nu trimite" (declined).
 * auto_for_lead_id is UNIQUE: one request can have at most one automatically prepared draft.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $t) {
            $t->string('approval_status', 20)->nullable()->index(); // pending|approved|declined
            $t->timestamp('approval_requested_at')->nullable();
            $t->timestamp('approval_decided_at')->nullable();
            $t->foreignId('approval_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('approval_note', 255)->nullable();
            $t->unsignedBigInteger('auto_for_lead_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('approval_decided_by');
            $t->dropUnique(['auto_for_lead_id']);
            $t->dropIndex(['approval_status']);
            $t->dropColumn(['approval_status', 'approval_requested_at', 'approval_decided_at', 'approval_note', 'auto_for_lead_id']);
        });
    }
};
