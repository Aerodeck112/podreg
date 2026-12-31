<?php

namespace App\Domain\Chat\Providers;

use App\Domain\Chat\Knowledge\Tokenizer;
use App\Domain\Chat\Safety\OutputFilter;

/**
 * Furnizorul implicit, fără rețea: răspuns EXTRACTIV — propozițiile cele mai potrivite din cea mai bună bucată publicată
 * (sau răspunsul aprobat întreg, pentru întrebările frecvente), precedat de faptele calculate pe server.
 * Nu generează text nou, deci nu poate inventa.
 */
class LocalFaqProvider implements ChatProvider
{
    public function name(): string
    {
        return 'local';
    }

    public function reply(ProviderRequest $r): ProviderReply
    {
        $parts = $r->facts;
        $used = [];
        $top = $r->chunks[0] ?? null;
        if ($top) {
            $extract = $top->kind === 'faq' ? OutputFilter::clean($top->body, 700) : $this->extract($top->body, $r->terms, $r->locale);
            if ($extract !== '') {
                $parts[] = $extract;
                $used[] = $top->id;
            }
        }
        $text = trim(implode(' ', $parts));

        return new ProviderReply($text, $text !== '', $used, $r->needs !== [], 0, 0, 'local');
    }

    /** Cel mult 3 propoziții care conțin termenii întrebării, în ordinea din text. */
    private function extract(string $body, array $terms, string $locale): string
    {
        $sentences = Tokenizer::sentences($body);
        $scored = [];
        foreach ($sentences as $i => $s) {
            $hits = count(array_intersect($terms, array_unique(Tokenizer::tokens($s, $locale))));
            if ($hits > 0) {
                $scored[] = ['i' => $i, 'hits' => $hits, 's' => $s];
            }
        }
        if ($scored === []) {
            return OutputFilter::clean(implode(' ', array_slice($sentences, 0, 2)), 420);
        }
        usort($scored, fn ($a, $b) => [$b['hits'], $a['i']] <=> [$a['hits'], $b['i']]);
        $pick = array_slice($scored, 0, 3);
        usort($pick, fn ($a, $b) => $a['i'] <=> $b['i']);
        $out = '';
        foreach ($pick as $p) {
            if ($out !== '' && mb_strlen($out) + mb_strlen($p['s']) > 520) {
                break;
            }
            $out = trim($out.' '.rtrim($p['s']));
        }

        return OutputFilter::clean($out, 600);
    }
}
