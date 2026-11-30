<?php

declare(strict_types=1);

namespace App\Integrations;

final class StubConnector implements Connector
{
    public function __construct(
        private readonly string $codeName,
        private readonly string $labelName
    ) {
    }

    public function code(): string
    {
        return $this->codeName;
    }

    public function label(): string
    {
        return $this->labelName;
    }

    public function acceptsFile(): bool
    {
        return true;
    }

    public function test(array $config): string
    {
        return \App\Core\LocalOnly::vendorIdleMessage($this->labelName);
    }
}
