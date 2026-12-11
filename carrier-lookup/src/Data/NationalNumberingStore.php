<?php

declare(strict_types=1);

namespace CarrierLookup\Data;

/**
 * Local indexes for national numbering-plan dumps (CRTC/CNA, Ofcom, etc.).
 *
 * Files are produced by bin/sync-public-data.php from official public downloads.
 */
final class NationalNumberingStore
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $crtc = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $ofcom = null;

    public function __construct(
        private readonly string $dataDir,
    ) {
    }

    public function hasCrtc(): bool
    {
        return is_file($this->crtcPath());
    }

    public function hasOfcom(): bool
    {
        return is_file($this->ofcomPath());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lookupCrtcNpaNxx(string $npa, string $nxx): ?array
    {
        $this->ensureCrtc();
        return $this->crtc[$npa . '-' . $nxx] ?? null;
    }

    /**
     * Longest-prefix match against Ofcom block allocations.
     *
     * @return array<string, mixed>|null
     */
    public function lookupOfcom(string $nationalDigits): ?array
    {
        $this->ensureOfcom();
        if ($this->ofcom === null || $this->ofcom === []) {
            return null;
        }

        $best = null;
        $bestLen = 0;
        foreach ($this->ofcom as $prefix => $row) {
            $len = strlen($prefix);
            if ($len > $bestLen && str_starts_with($nationalDigits, $prefix)) {
                $best = $row;
                $bestLen = $len;
            }
        }

        return $best;
    }

    public function crtcPath(): string
    {
        return $this->dataDir . '/crtc_co_codes.json';
    }

    public function ofcomPath(): string
    {
        return $this->dataDir . '/ofcom_blocks.json';
    }

    private function ensureCrtc(): void
    {
        if ($this->crtc !== null) {
            return;
        }
        $this->crtc = [];
        if (!is_file($this->crtcPath())) {
            return;
        }
        $raw = file_get_contents($this->crtcPath());
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data)) {
            $this->crtc = $data;
        }
    }

    private function ensureOfcom(): void
    {
        if ($this->ofcom !== null) {
            return;
        }
        $this->ofcom = [];
        if (!is_file($this->ofcomPath())) {
            return;
        }
        $raw = file_get_contents($this->ofcomPath());
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data)) {
            $this->ofcom = $data;
        }
    }
}
