<?php

declare(strict_types=1);

namespace App\Integrations;

final class CsvConnector implements Connector
{
    public function code(): string
    {
        return 'csv';
    }

    public function label(): string
    {
        return 'CSV file';
    }

    public function acceptsFile(): bool
    {
        return true;
    }

    public function test(array $config): string
    {
        return 'CSV import is available. Upload a file on this page. No remote system is contacted.';
    }
}
