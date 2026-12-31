<?php

use App\Domain\Chat\ChatServiceProvider;
use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\Knowledge\Indexer;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Chat\Unanswered;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

/*
 | Asistent AI — joburi scurte pentru cron-ul cPanel (schedule:run), fără worker permanent.
 */
app()->register(ChatServiceProvider::class);

Artisan::command('chat:reindex-dirty', function (Indexer $indexer) {
    if (! Schema::hasTable('knowledge_dirty')) {
        return;
    }
    $this->info('Surse reindexate: '.$indexer->processDirty());
})->purpose('Reindexează în indexul asistentului paginile editate de la ultima rulare');

Artisan::command('chat:reindex', function (Indexer $indexer) {
    if (! Schema::hasTable('knowledge_chunks')) {
        return;
    }
    foreach ($indexer->rebuild() as $type => $n) {
        $this->line(str_pad(Indexer::TYPE_LABELS[$type] ?? $type, 22).$n.' bucăți');
    }
})->purpose('Reconstruiește complet indexul asistentului din conținutul publicat');

Artisan::command('chat:purge', function () {
    if (! Schema::hasTable('chat_conversations')) {
        return;
    }
    $days = max(1, (int) ChatSettings::get('retention_days', 90));
    $ids = Conversation::where(fn ($q) => $q->where('last_activity_at', '<', now()->subDays($days))->orWhere(fn ($q) => $q->whereNull('last_activity_at')->where('created_at', '<', now()->subDays($days))))->limit(500)->pluck('id');
    Message::whereIn('conversation_id', $ids)->delete();
    $n = Conversation::whereIn('id', $ids)->delete();
    $u = Unanswered::whereNotNull('resolved_at')->where('resolved_at', '<', now()->subDays($days))->delete();
    $this->info("Conversații șterse (mai vechi de {$days} zile): {$n}; întrebări rezolvate șterse: {$u}");
})->purpose('Șterge conversațiile asistentului mai vechi decât perioada de retenție');

Schedule::command('chat:reindex-dirty')->everyMinute()->withoutOverlapping(5);
Schedule::command('chat:reindex')->dailyAt('03:10')->withoutOverlapping(30);
Schedule::command('chat:purge')->dailyAt('03:40')->withoutOverlapping(30);
