<?php

namespace App\Domain\Chat\Providers;

use App\Models\Chat\KnowledgeChunk;

final class ProviderRequest
{
    /**
     * @param  array<int,array{role:string,text:string}>  $history  ultimele replici, deja mascate
     * @param  KnowledgeChunk[]  $chunks  bucăți publicate, în ordinea relevanței
     * @param  string[]  $facts  propoziții construite de server (preț/disponibilitate/livrare)
     * @param  string[]  $needs  ce trebuie verificat de echipă
     * @param  string[]  $terms  termenii întrebării (pentru extragere locală)
     */
    public function __construct(
        public readonly string $locale,
        public readonly string $question,        // mascat (fără e-mail/telefon)
        public readonly array $history = [],
        public readonly array $chunks = [],
        public readonly array $facts = [],
        public readonly array $needs = [],
        public readonly array $terms = [],
        public readonly ?string $itemTitle = null,
        public readonly ?string $tone = null,
    ) {}
}
