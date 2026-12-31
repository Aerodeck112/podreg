<?php

namespace App\Filament\Pages\Chat;

use App\Domain\Chat\ChatSettings;
use App\Domain\Chat\Knowledge\Indexer;
use App\Domain\Ops\Security\Audit;
use App\Models\Chat\KnowledgeChunk;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** „Asistent AI → Surse”: ce este indexat acum (pe limbă și tip), ce așteaptă reindexarea, reindexare manuală. */
class AssistantSources extends Page
{
    protected static ?string $slug = 'asistent/surse';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static ?string $navigationLabel = 'Surse indexate';

    protected static ?string $title = 'Asistent AI — surse indexate';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.chat.sources';

    public string $locale = 'ro';

    public string $type = '';

    public string $search = '';

    public static function canAccess(): bool
    {
        return Gate::allows('ai.manage');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reindex')->label('Reindexează tot acum')->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()->modalHeading('Reconstruiești indexul asistentului?')
                ->modalDescription('Indexul se reface doar din conținutul publicat și din întrebările aprobate. Durează câteva secunde; asistentul rămâne disponibil.')
                ->modalSubmitActionLabel('Reindexează')
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    $counts = app(Indexer::class)->rebuild();
                    Audit::log('chat.index.rebuilt', null, null, $counts);
                    Notification::make()->title('Index reconstruit: '.array_sum($counts).' fragmente.')->success()->send();
                }),
        ];
    }

    /** @return array<string,array<string,array{sources:int,chunks:int}>> tip → limbă → numere */
    public function matrix(): array
    {
        $out = [];
        foreach (KnowledgeChunk::query()->select('source_type', 'locale', DB::raw('count(*) as chunks'), DB::raw('count(distinct source_id) as sources'))->groupBy('source_type', 'locale')->get() as $r) {
            $out[$r->source_type][$r->locale] = ['sources' => (int) $r->sources, 'chunks' => (int) $r->chunks];
        }

        return $out;
    }

    /** @return array<int,object> surse (o linie pe pagină), filtrate */
    public function sources(): array
    {
        return KnowledgeChunk::query()
            ->select('source_type', 'source_id', 'locale', DB::raw('min(title) as title'), DB::raw('min(url) as url'), DB::raw('count(*) as chunks'), DB::raw('max(updated_at) as indexed_at'))
            ->where('locale', $this->locale)
            ->when($this->type !== '', fn ($q) => $q->where('source_type', $this->type))
            ->when(trim($this->search) !== '', fn ($q) => $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%'))
            ->groupBy('source_type', 'source_id', 'locale')->orderBy('source_type')->orderBy('title')->limit(200)->get()->all();
    }

    public function pending(): int
    {
        return (int) DB::table('knowledge_dirty')->count();
    }

    public function lastIndexed(): ?string
    {
        $at = KnowledgeChunk::max('updated_at');

        return $at ? Carbon::parse($at)->timezone((string) config('podreg.display_timezone', 'Europe/Bucharest'))->format('d.m.Y H:i') : null;
    }

    /** @return array{paths:string[], phrases:string[]} */
    public function exclusions(): array
    {
        return ['paths' => ChatSettings::list('exclusions.paths'), 'phrases' => ChatSettings::list('exclusions.phrases')];
    }

    /** @return string[] */
    public function locales(): array
    {
        return Indexer::locales();
    }
}
