<?php

declare(strict_types=1);

namespace CarrierLookup\Data;

/**
 * Local NANPA NPA-NXX assignment index built from official public downloads.
 *
 * Source: https://nationalnanpa.com/nanp1/allutlzd.zip (utilized CO codes)
 * Optional NPA metadata: https://nationalnanpa.com/nanp1/npa_report.csv
 *
 * Run `php bin/sync-public-data.php` to refresh. Without local files the
 * NanpaAssignmentProvider skips gracefully.
 */
final class NanpaDataStore
{
    /** @var array<string, array{state:?string,ocn:?string,company:?string,rate_center:?string,use:?string}>|null */
    private ?array $nxxIndex = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $npaIndex = null;

    public function __construct(
        private readonly string $dataDir,
    ) {
    }

    public function isAvailable(): bool
    {
        return is_file($this->nxxPath()) || is_file($this->npaPath());
    }

    /**
     * @return array{state:?string,ocn:?string,company:?string,rate_center:?string,use:?string}|null
     */
    public function lookupNpaNxx(string $npa, string $nxx): ?array
    {
        $this->ensureNxxLoaded();
        $key = $npa . '-' . $nxx;

        return $this->nxxIndex[$key] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lookupNpa(string $npa): ?array
    {
        $this->ensureNpaLoaded();

        return $this->npaIndex[$npa] ?? null;
    }

    public function nxxPath(): string
    {
        return $this->dataDir . '/nanpa_npa_nxx.json';
    }

    public function npaPath(): string
    {
        return $this->dataDir . '/nanpa_npa.json';
    }

    private function ensureNxxLoaded(): void
    {
        if ($this->nxxIndex !== null) {
            return;
        }
        $this->nxxIndex = [];
        $path = $this->nxxPath();
        if (!is_file($path)) {
            return;
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data)) {
            /** @var array<string, array{state:?string,ocn:?string,company:?string,rate_center:?string,use:?string}> $data */
            $this->nxxIndex = $data;
        }
    }

    private function ensureNpaLoaded(): void
    {
        if ($this->npaIndex !== null) {
            return;
        }
        $this->npaIndex = [];
        $path = $this->npaPath();
        if (!is_file($path)) {
            return;
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data)) {
            /** @var array<string, array<string, mixed>> $data */
            $this->npaIndex = $data;
        }
    }
}
