<?php

namespace App\Console\Commands\Import;

use App\Domain\Import\Http\PoliteClient;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Wp\Discoverer;
use App\Domain\Import\Wp\WpImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeltaCommand extends Command
{
    use Concerns;

    protected $signature = 'podreg:import:delta
        {--only=* : Doar aceste căi (ex. /contact/); acceptă * la final}
        {--limit=0 : Număr maxim de surse verificate}
        {--discover : Reia întâi sitemap-urile și REST-ul pentru URL-uri noi (fără crawl complet)}
        {--no-media : Nu descărca media nouă}
        {--dry-run : Arată ce s-ar schimba, fără a salva}';

    protected $description = 'Migrare: reimport incremental — doar ce s-a schimbat (hash); editările locale nu se suprascriu (devin propuneri editoriale)';

    public function handle(PoliteClient $http): int
    {
        $journal = $this->journal('import:delta');
        $dry = (bool) $this->option('dry-run');
        if ($dry) {
            DB::beginTransaction();
        }
        if ($this->option('discover')) {
            (new Discoverer($http, $journal))->run(['crawl' => false]);
        }
        $only = (array) $this->option('only');
        $sources = ImportSource::where('type', 'page')->whereIn('state', ['imported', 'fetched', 'discovered'])->orderByRaw("case when locale = 'ro' then 0 else 1 end")->orderBy('id')->get()
            ->filter(function (ImportSource $s) use ($only) {
                if (! $only) {
                    return true;
                }
                foreach ($only as $p) {
                    $p = 'wp:'.ltrim(str_starts_with($p, 'wp:') ? substr($p, 3) : $p);
                    if (str_ends_with($p, '*') ? str_starts_with($s->source_key, rtrim($p, '*')) : $s->source_key === $p) {
                        return true;
                    }
                }

                return false;
            })->values();
        if (($limit = (int) $this->option('limit')) > 0) {
            $sources = $sources->take($limit);
        }
        $importer = new WpImporter($http, $journal);
        $rows = [];
        $blocked = 0;
        foreach ($sources as $src) {
            $before = $src->only(['state', 'entity_type', 'entity_id', 'new_path', 'extract_hash', 'http_status', 'raw_path', 'content_hash', 'canonical', 'redirect_to']);
            try {
                $result = $importer->import($src, ['refetch' => true, 'media' => ! $this->option('no-media') && ! $dry]);
            } catch (\Throwable $e) {
                $result = 'error';
                $journal->error('delta_error', $src->source_key, $e->getMessage());
            }
            if (in_array($result, ['exception', 'error'], true) && $before['state'] === 'imported' && ($src->meta['exception_kind'] ?? '') !== 'untranslated') {
                // sursa a dispărut sau e blocată: entitatea locală NU se șterge; semnalăm
                $reason = $src->exception_reason;
                // sursa își păstrează ultima stare bună (arhivă, hash, entitate); problema se notează separat
                $meta = array_diff_key((array) $src->meta, ['exception_kind' => 1]);
                $src->forceFill($before + ['exception_reason' => null, 'meta' => $meta + ['delta_issue' => $reason, 'delta_issue_at' => now()->toIso8601String()]])->save();
                $journal->warn('source_unavailable', $src->source_key, 'Sursa nu mai este disponibilă: '.$reason.' — entitatea locală păstrată.');
                $result = 'source_unavailable';
                $blocked = str_contains((string) $reason, 'verificare') ? $blocked + 1 : 0;
            } else {
                $blocked = 0;
                if (isset($src->meta['delta_issue']) && in_array($result, ['unchanged', 'updated', 'proposal'], true)) {
                    $src->forceFill(['meta' => array_diff_key((array) $src->meta, ['delta_issue' => 1, 'delta_issue_at' => 1])])->save(); // sursa a revenit
                }
            }
            $journal->count('delta_'.$result);
            if ($result !== 'unchanged') {
                $rows[] = [$src->source_key, $src->locale, $result, mb_substr((string) ($result === 'source_unavailable' ? $src->meta['delta_issue'] : $src->exception_reason), 0, 80)];
            }
            if ($blocked >= 3) {
                $this->error('Trei ecrane de verificare consecutive: opresc rularea; reia mai târziu.');
                break;
            }
        }
        $rows ? $this->table(['Sursă', 'Limbă', 'Rezultat', 'Detalii'], $rows) : $this->info('Nicio schimbare față de ultima preluare.');
        $this->printStats($journal->finish() + ['surse_verificate' => $sources->count(), 'cereri_http' => $http->requests]);
        if ($dry) {
            DB::rollBack();
            $this->warn('DRY-RUN: nicio modificare salvată.');
        }

        return self::SUCCESS;
    }
}
