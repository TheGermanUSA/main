<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

final class HttpResponse
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly ?array $json,
        public readonly ?string $error = null,
    ) {
    }

    public function ok(): bool
    {
        return $this->error === null && $this->status >= 200 && $this->status < 300 && $this->json !== null;
    }
}
