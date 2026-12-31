<?php

namespace App\Domain\Chat\Knowledge;

use App\Models\Chat\KnowledgeChunk;
use App\Models\Chat\KnowledgeTerm;

/**
 * Căutare BM25 calculată în PHP peste indexul inversat (fără FULLTEXT specific unui motor).
 * Întoarce doar bucăți a căror sursă este publică în momentul căutării (verificare la citire).
 */
class Search
{
    private const K1 = 1.4;

    private const B = 0.6;

    public function __construct(private Indexer $indexer) {}

    /**
     * @param  array{exclude_title?:?string}  $opts
     * @return array{hits: array<int,array{chunk:KnowledgeChunk,score:float}>, coverage: float, terms: string[], unknown: string[]}
     */
    public function find(string $query, string $locale, ?int $itemId = null, int $limit = 4, array $opts = []): array
    {
        $terms = array_values(array_unique(Tokenizer::tokens($query, $locale)));
        $empty = ['hits' => [], 'coverage' => 0.0, 'terms' => $terms, 'unknown' => $terms];
        if ($terms === []) {
            return $empty;
        }
        $stats = KnowledgeChunk::where('locale', $locale)->selectRaw('count(*) as n, coalesce(sum(length), 0) as total')->first();
        $n = (int) $stats->n;
        if ($n === 0) {
            return $empty;
        }
        $avg = max(1.0, ((float) $stats->total) / $n);

        $postings = KnowledgeTerm::where('locale', $locale)->whereIn('term', $terms)->get(['chunk_id', 'term', 'tf']);
        $df = $postings->groupBy('term')->map->count();
        $idf = [];
        foreach ($terms as $t) {
            $d = (int) ($df[$t] ?? 0);
            $idf[$t] = log(1 + ($n - $d + 0.5) / ($d + 0.5));
        }
        $totalIdf = array_sum($idf) ?: 1.0;
        if ($postings->isEmpty()) {
            return $empty;
        }
        // termeni care nu apar nicăieri în conținutul publicat (subiecte despre care site-ul nu spune nimic)
        $unknown = array_values(array_filter($terms, fn ($t) => ! isset($df[$t]) && ! ctype_digit($t)));

        $chunks = KnowledgeChunk::whereIn('id', $postings->pluck('chunk_id')->unique()->all())->get()->keyBy('id');
        $scores = [];
        $matched = [];
        foreach ($postings as $p) {
            $c = $chunks[$p->chunk_id] ?? null;
            if (! $c) {
                continue;
            }
            $tf = (float) $p->tf;
            $scores[$c->id] = ($scores[$c->id] ?? 0) + $idf[$p->term] * ($tf * (self::K1 + 1)) / ($tf + self::K1 * (1 - self::B + self::B * $c->length / $avg));
            $matched[$c->id][$p->term] = true;
        }

        $rows = [];
        foreach ($scores as $id => $score) {
            $c = $chunks[$id];
            if (! empty($opts['exclude_title']) && preg_match($opts['exclude_title'], $c->title)) {
                continue;
            }
            $cov = array_sum(array_intersect_key($idf, $matched[$id])) / $totalIdf;
            $score *= 0.5 + $cov;                       // bucățile care acoperă mai mult din întrebare urcă
            if ($itemId && (int) $c->catalog_item_id === $itemId) {
                $score *= 1.35;                         // contextul modelului de pe pagina curentă
            }
            if ($c->kind === 'faq') {
                $score *= 1.25;                         // răspuns aprobat explicit
            }
            $rows[] = ['chunk' => $c, 'score' => $score, 'coverage' => $cov];
        }
        usort($rows, fn ($a, $b) => $b['score'] <=> $a['score']);

        $hits = [];
        foreach ($rows as $r) {
            if (count($hits) >= $limit) {
                break;
            }
            if ($this->indexer->stillPublic($r['chunk'])) {
                $hits[] = $r;
            }
        }

        return ['hits' => $hits, 'coverage' => $hits ? (float) $hits[0]['coverage'] : 0.0, 'terms' => $terms, 'unknown' => $unknown];
    }
}
