<?php

declare(strict_types=1);

namespace App\Integrations;

interface Connector
{
    public function code(): string;

    public function label(): string;

    /** True only when this adapter can accept an inbound file in this release. */
    public function acceptsFile(): bool;

    /** External vendor calls are disabled. Stubs explain that instead of pretending to connect. */
    public function test(array $config): string;
}
