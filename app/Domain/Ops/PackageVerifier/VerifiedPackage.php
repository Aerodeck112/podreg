<?php

namespace App\Domain\Ops\PackageVerifier;

final class VerifiedPackage
{
    public function __construct(
        public readonly Manifest $manifest,
        public readonly string $zipPath,
        public readonly string $zipSha256,
        public readonly ?string $stagingDir,
        public readonly string $manifestJson,
        public readonly string $signature,
    ) {}
}
