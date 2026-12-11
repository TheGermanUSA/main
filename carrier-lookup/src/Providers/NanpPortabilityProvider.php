<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Licensed NPAC-derived / Port PS-style number portability API.
 * Requires NANP_PORTABILITY_API_URL + NANP_PORTABILITY_API_KEY.
 */
final class NanpPortabilityProvider extends AbstractHttpProvider
{
    public function __construct(
        private readonly ?string $apiUrl,
        private readonly ?string $apiKey,
    ) {
    }

    protected function source(): string
    {
        return 'nanp_portability';
    }

    public function getLabel(): string
    {
        return 'NANP / NPAC portability (licensed API)';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->apiUrl && (bool) $this->apiKey;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }
        if ((int) $normalized['country_code'] !== 1) {
            $result->markProviderSkipped($this->source(), 'not a NANP (+1) number');

            return null;
        }

        $url = rtrim((string) $this->apiUrl, '/') . '?' . http_build_query([
            'number' => $normalized['e164'],
        ]);

        return new HttpRequest(
            'GET',
            $url,
            [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $this->apiKey,
            ]
        );
    }

    public function applyResponse(array $normalized, LookupResult $result, HttpResponse $response): void
    {
        if (!$response->ok()) {
            $this->fail($result, 'HTTP ' . $response->status);

            return;
        }
        $data = $response->json ?? [];
        $src = $this->source();
        $result->markProviderUsed($src);

        foreach (
            [
                'carrier' => ['carrier', 'spid_carrier_name', 'service_provider'],
                'ported_carrier' => ['ported_carrier', 'new_spid_name'],
                'lrn' => ['lrn', 'location_routing_number'],
                'ocn' => ['ocn', 'operating_company_number'],
                'line_type' => ['line_type', 'lineType'],
            ] as $field => $candidates
        ) {
            foreach ($candidates as $candidate) {
                if (!empty($data[$candidate])) {
                    $result->add($field, $data[$candidate], $src);
                    break;
                }
            }
        }
        if (isset($data['ported'])) {
            $result->add('ported', (bool) $data['ported'], $src);
        }
    }
}
