<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;
use libphonenumber\PhoneNumber;

/**
 * HTTP enrichment provider that can be executed via curl_multi.
 */
interface ConcurrentHttpProviderInterface extends ProviderInterface
{
    /**
     * Build the HTTP request, or return null to skip (also call markProviderSkipped).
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
    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest;

    /**
     * Apply a successful or failed HTTP response onto the shared result.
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
    public function applyResponse(array $normalized, LookupResult $result, HttpResponse $response): void;
}
