<?php

namespace App\Domain\Import\Http;

final class FetchResult
{
    /**
     * @param  array<int,array{url:string,status:int,location:?string}>  $chain
     * @param  array<string,string>  $headers
     */
    public function __construct(
        public readonly string $requestedUrl,
        public readonly string $finalUrl,
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly array $chain = [],
        public readonly ?string $error = null,
    ) {}

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function redirected(): bool
    {
        return count($this->chain) > 1;
    }

    /** Prima țintă de redirect (dacă cererea inițială a răspuns 3xx). */
    public function firstRedirect(): ?string
    {
        return $this->chain[0]['location'] ?? null;
    }

    public function firstStatus(): int
    {
        return $this->chain[0]['status'] ?? $this->status;
    }

    public function contentType(): string
    {
        return strtolower(trim(explode(';', $this->headers['content-type'] ?? '')[0]));
    }

    public function isHtml(): bool
    {
        return str_contains($this->contentType(), 'html') || (str_contains(substr($this->body, 0, 600), '<html'));
    }

    public function sha256(): string
    {
        return hash('sha256', $this->body);
    }
}
