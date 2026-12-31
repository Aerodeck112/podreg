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
    private const PRICE_WORDS = 'preț prețul prețuri cost costul costă costa price prices cost costs prix coût coûte tarif цена цената струва';

    public function name(): string
    {
        return 'local';
    }

    public function reply(ProviderRequest $r): ProviderReply
    {
        $parts = $r->facts;
        $used = [];
        foreach ($r->chunks as $chunk) {
            $faq = $chunk->kind === 'faq';
            // Prețurile nu sunt în index: dacă serverul a răspuns deja la „cât costă”, o propoziție oarecare care conține
            // „cost/preț” (de ex. despre o opțiune) nu are ce căuta lângă răspuns.
            $terms = $r->facts !== [] && ! $faq ? array_values(array_diff($r->terms, Tokenizer::tokens(self::PRICE_WORDS, $r->locale))) : $r->terms;
            if ($terms === []) {
                continue;
            }
            $extract = $this->extract($faq, $chunk->title, $chunk->body, $terms, $r->locale);
            if ($extract !== '') {
                $parts[] = $extract;
                $used[] = $chunk->id;
                break; // o singură sursă: răspuns scurt, fără amestec între pagini
            }
        }
        $text = trim(implode(' ', $parts));

        return new ProviderReply($text, $text !== '', $used, $r->needs !== [], 0, 0, 'local');
    }

    /**
     * Cel mult 2 propoziții care conțin termenii întrebării, cea mai potrivită prima. Ca să nu răspundă pe potriviri
     * întâmplătoare, cea mai bună propoziție trebuie să acopere majoritatea termenilor care nu sunt deja în titlu.
     */
    private function extract(bool $faq, string $title, string $body, array $terms, string $locale): string
    {
        $rest = array_values(array_diff($terms, Tokenizer::tokens($title, $locale)));
        if ($faq) {
            // răspuns aprobat: se dă întreg, dacă întrebarea lui acoperă întrebarea vizitatorului
            $inBody = count(array_intersect($rest, Tokenizer::tokens($body, $locale)));

            return count($rest) - $inBody <= count($terms) * 0.4 ? OutputFilter::clean($body, 700) : '';
        }
        $sentences = Tokenizer::sentences($body);
        if ($rest === []) {
            return OutputFilter::clean(implode(' ', array_slice($sentences, 0, 2)), 420); // întrebare doar despre subiectul paginii
        }
        $scored = [];
        foreach ($sentences as $i => $s) {
            $hits = count(array_intersect($rest, array_unique(Tokenizer::tokens($s, $locale))));
            if ($hits > 0) {
                $scored[] = ['i' => $i, 'hits' => $hits, 's' => $s];
            }
        }
        usort($scored, fn ($a, $b) => [$b['hits'], $a['i']] <=> [$a['hits'], $b['i']]);
        if ($scored === [] || $scored[0]['hits'] / count($rest) < 0.6) {
            return '';
        }
        // cea mai potrivită propoziție prima; a doua doar dacă încape (răspuns scurt)
        $out = '';
        foreach (array_slice($scored, 0, 2) as $p) {
            if ($out !== '' && mb_strlen($out) + mb_strlen($p['s']) > 480) {
                break;
            }
            $out = trim($out.' '.rtrim($p['s']));
        }

        return OutputFilter::clean($out, 600);
    }
}
