<?php

declare(strict_types=1);

namespace App\Integrations;

interface Connector
{
    public function code(): string;

    public function label(): string;

    /** True only when this adapter can accept an inbound file in this release. */
    public function acceptsFile(): bool;

    /**
     * Report readiness without leaving the server.
     * Implementations must not open a socket. App\Core\LocalOnly refuses to boot if they do.
     */
    public function test(array $config): string;
}
