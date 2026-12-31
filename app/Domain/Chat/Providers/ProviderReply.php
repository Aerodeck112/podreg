<?php

namespace App\Domain\Chat\Providers;

final class ProviderReply
{
    /** @param int[] $usedChunkIds */
    public function __construct(
        public readonly string $text,
        public readonly bool $answered,
        public readonly array $usedChunkIds = [],
        public readonly bool $suggestHandoff = false,
        public readonly int $tokensIn = 0,
        public readonly int $tokensOut = 0,
        public readonly string $provider = 'local',
        public readonly ?string $model = null,
    ) {}
}
