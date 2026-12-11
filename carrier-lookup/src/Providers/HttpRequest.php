<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

/** Descriptor for a concurrent HTTP enrichment call. */
final class HttpRequest
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers = [],
        public readonly ?string $body = null,
        public readonly ?string $username = null,
        public readonly ?string $password = null,
        public readonly int $timeout = 12,
    ) {
    }
}
