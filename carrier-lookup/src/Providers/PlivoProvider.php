<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/** @see https://www.plivo.com/docs/lookup/overview */
final class PlivoProvider extends AbstractHttpProvider
{
    public function __construct(
        private readonly ?string $authId,
        private readonly ?string $authToken,
    ) {
    }

    protected function source(): string
    {
        return 'plivo';
    }

    public function getLabel(): string
    {
        return 'Plivo Lookup';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->authId && (bool) $this->authToken;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }

        return new HttpRequest(
            'GET',
            'https://lookup.plivo.com/v1/Number/' . rawurlencode($normalized['e164']) . '?type=carrier',
            ['Accept' => 'application/json'],
            null,
            $this->authId,
            $this->authToken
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

        if (!empty($data['country']['iso2'])) {
            $result->add('region_code', $data['country']['iso2'], $src);
        }
        if (!empty($data['country']['name'])) {
            $result->add('country_name', $data['country']['name'], $src);
        }
        $format = $data['format'] ?? null;
        if (is_array($format)) {
            if (!empty($format['national'])) {
                $result->add('national_format', $format['national'], $src);
            }
            if (!empty($format['international'])) {
                $result->add('international_format', $format['international'], $src);
            }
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
            if (isset($carrier['ported'])) {
                $ported = $carrier['ported'];
                if ($ported === 'yes' || $ported === true) {
                    $result->add('ported', true, $src);
                } elseif ($ported === 'no' || $ported === false) {
                    $result->add('ported', false, $src);
                }
            }
        }
    }
}
