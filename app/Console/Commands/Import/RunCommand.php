<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Wp\WpImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunCommand extends Command
{
    use Concerns;

    protected $signature = 'podreg:import:run
        {--only=* : Doar aceste căi sau chei (ex. /tiny-house-23/ sau wp:/en/); acceptă * la final}
        {--limit=0 : Număr maxim de surse procesate în această rulare (loturi)}
        {--locale= : Doar o limbă (ro|en)}
        {--resume : Sari peste sursele deja importate (reluare după întrerupere)}
        {--refetch : Preia din nou HTML-ul de pe site (altfel folosește arhiva brută existentă)}
        {--reextract : Reextrage din HTML-ul arhivat (după actualizarea extractorului), fără rețea}
        {--retry-challenged : Reîncearcă sursele blocate anterior de un ecran de verificare}
        {--no-media : Nu descărca media}
        {--no-video : Nu descărca fișierele video}
        {--dry-run : Simulează: nimic nu se salvează în baza de date și nu se descarcă media}';

    protected $aliases = ['podreg:import:fetch', 'podreg:import'];

    protected $description = 'Migrare: arhivează HTML-ul original, extrage semantic și importă ca draft (Category / CatalogItem / Page / Media / Price / Revision)';

    public function handle(PoliteClient $http): int
    {
        $journal = $this->journal('import:run');
        $dry = (bool) $this->option('dry-run');
        $query = ImportSource::query()->where('type', 'page')->orderByRaw("case when locale = 'ro' then 0 else 1 end")
            ->orderByRaw("case when source_key = 'wp:/' then 0 else 1 end")->orderByRaw('length(source_key)')->orderBy('id');
        if ($locale = $this->option('locale')) {
            $query->where('locale', $locale);
        }
        if ($this->option('resume')) {
            $query->where('state', '!=', 'imported');
        }
        $sources = $query->get()->filter(fn (ImportSource $s) => $this->matches($s))->values();
        if ($this->option('retry-challenged')) {
            foreach ($sources as $s) {
                if (($s->meta['exception_kind'] ?? null) === 'challenge') {
                    $s->forceFill(['state' => 'discovered', 'raw_path' => null])->save();
                }
            }
        }
        if (($limit = (int) $this->option('limit')) > 0) {
            $sources = $sources->take($limit);
        }
        if ($sources->isEmpty()) {
            $this->warn('Nicio sursă potrivită. Rulează întâi podreg:import:discover sau verifică --only.');

            return self::SUCCESS;
        }
        if ($dry) {
            DB::beginTransaction();
        }
        $importer = new WpImporter($http, $journal);
        $rows = [];
        $consecutiveBlocks = 0;
        foreach ($sources as $src) {
            try {
                $result = $importer->import($src, ['refetch' => (bool) $this->option('refetch'), 'reextract' => (bool) $this->option('reextract'), 'media' => ! $this->option('no-media') && ! $dry, 'video' => ! $this->option('no-video')]);
            } catch (\Throwable $e) {
                $result = 'error';
                $src->forceFill(['state' => 'error', 'exception_reason' => mb_substr($e->getMessage(), 0, 250)])->save();
                $journal->error('import_error', $src->source_key, $e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());
            }
            $journal->count('result_'.$result);
            $rows[] = [$src->source_key, $src->locale, $result, $src->entity_type ? class_basename($src->entity_type).'#'.$src->entity_id : '—', mb_substr((string) $src->exception_reason, 0, 70)];
            // protecția site-ului s-a activat: ne oprim politicos, fără a insista
            $consecutiveBlocks = ($src->meta['exception_kind'] ?? null) === 'challenge' && $src->fetched_at?->gt(now()->subMinute()) ? $consecutiveBlocks + 1 : 0;
            if ($consecutiveBlocks >= 3) {
                $this->error('Trei ecrane de verificare consecutive: opresc rularea. Reia mai târziu cu --resume (eventual IMPORT_DELAY_MS mai mare).');
                break;
            }
        }
        $this->table(['Sursă', 'Limbă', 'Rezultat', 'Entitate', 'Excepție'], $rows);
        $this->printStats($journal->finish() + ['cereri_http' => $http->requests]);
        if ($dry) {
            DB::rollBack();
            $this->warn('DRY-RUN: nicio modificare salvată.');
        }
        $this->line('Jurnal: '.$journal->logFile());

        return self::SUCCESS;
    }

    private function matches(ImportSource $s): bool
    {
        $only = (array) $this->option('only');
        if (! $only) {
            return true;
        }
        foreach ($only as $pattern) {
            $pattern = str_starts_with($pattern, 'wp:') ? $pattern : 'wp:'.(parse_url($pattern, PHP_URL_PATH) ?: $pattern);
            if (str_ends_with($pattern, '*') ? str_starts_with($s->source_key, rtrim($pattern, '*')) : $s->source_key === $pattern) {
                return true;
            }
        }

        return false;
    }
}
