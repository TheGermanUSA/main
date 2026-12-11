<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;
use libphonenumber\PhoneNumber;

interface ProviderInterface
{
    /**
     * Machine-readable provider name used for field provenance.
     */
    public function getName(): string;

    /**
     * Human-readable label for UI/docs.
     */
    public function getLabel(): string;

    /**
     * Whether this provider has the credentials / config it needs.
     * Local providers always return true; online adapters return false when keys are missing.
     */
    public function isConfigured(): bool;

    /**
     * Enrich (or fully populate) a lookup result for the given E.164 number.
     * Implementations must be safe to call when not configured (no-op / skip).
     *
     * @param array{
     *   e164: string,
     *   national: string,
     *   international: string,
     *   rfc3966: string,
     *   country_code: int,
     *   region_code: ?string,
     *   national_number: string,
     *   parsed: PhoneNumber
     * } $normalized
     */
    public function lookup(array $normalized, LookupResult $result): void;
}
