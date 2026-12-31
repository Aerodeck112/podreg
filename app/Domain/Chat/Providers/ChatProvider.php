<?php

namespace App\Domain\Chat\Providers;

/** Un furnizor de răspunsuri. Primește DOAR date publice (bucăți publicate + fapte de pe server) și întrebarea vizitatorului. */
interface ChatProvider
{
    public function name(): string;

    /** @throws ProviderException când furnizorul nu poate răspunde (rețea, limită, răspuns invalid) */
    public function reply(ProviderRequest $request): ProviderReply;
}
