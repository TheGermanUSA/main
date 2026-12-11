<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/** @see https://developers.telnyx.com/docs/api/v2/number-lookup */
final class TelnyxProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'telnyx';
    }

    public function getLabel(): string
    {
        return 'Telnyx Number Lookup';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->apiKey;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }

        return new HttpRequest(
            'GET',
            'https://api.telnyx.com/v2/number_lookup/' . rawurlencode($normalized['e164']) . '?type=carrier',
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
        $data = $response->json['data'] ?? $response->json;
        if (!is_array($data)) {
            $this->fail($result, 'unexpected response shape');

            return;
        }

        $src = $this->source();
        $result->markProviderUsed($src);
        if (!empty($data['country_code'])) {
            $result->add('region_code', $data['country_code'], $src);
        }
        if (!empty($data['national_format'])) {
            $result->add('national_format', $data['national_format'], $src);
        }
        $carrier = $data['carrier'] ?? null;
        if (is_array($carrier)) {
            if (!empty($carrier['name'])) {
                $result->add('carrier', $carrier['name'], $src);
            }
            if (!empty($carrier['type'])) {
                $result->add('line_type', $carrier['type'], $src);
            }
            if (!empty($carrier['mobile_country_code'])) {
                $result->add('mcc', $carrier['mobile_country_code'], $src);
            }
            if (!empty($carrier['mobile_network_code'])) {
                $result->add('mnc', $carrier['mobile_network_code'], $src);
            }
        }
        $portability = $data['portability'] ?? null;
        if (is_array($portability)) {
            if (!empty($portability['spid_carrier_name'])) {
                $result->add('ported_carrier', $portability['spid_carrier_name'], $src);
            }
            if (isset($portability['lrn'])) {
                $result->add('lrn', $portability['lrn'], $src);
            }
        }
    }
}
