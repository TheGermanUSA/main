<?php

declare(strict_types=1);

namespace App\Integrations;

final class ConnectorRegistry
{
    /** @return array<string, Connector> */
    public static function all(): array
    {
        $connectors = [
            new CsvConnector(),
            new StubConnector('autotask', 'Autotask'),
            new StubConnector('datto_rmm', 'Datto RMM'),
            new StubConnector('halo_psa', 'Halo PSA'),
            new StubConnector('crm', 'CRM'),
            new StubConnector('accounting', 'Accounting'),
            new StubConnector('hr', 'HR'),
        ];
        $map = [];
        foreach ($connectors as $connector) {
            $map[$connector->code()] = $connector;
        }
        return $map;
    }

    public static function get(string $code): ?Connector
    {
        return self::all()[$code] ?? null;
    }
}
