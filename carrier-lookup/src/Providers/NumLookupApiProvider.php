<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/** @see https://numlookupapi.com/docs/ */
final class NumLookupApiProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'numlookupapi';
    }

    public function getLabel(): string
    {
        return 'NumLookupAPI';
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

        $url = 'https://api.numlookupapi.com/v1/validate/' . rawurlencode(ltrim($normalized['e164'], '+'))
            . '?' . http_build_query(['apikey' => $this->apiKey]);

        return new HttpRequest('GET', $url, [
            'Accept' => 'application/json',
            'apikey' => (string) $this->apiKey,
        ]);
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

        if (isset($data['valid'])) {
            $result->add('valid', (bool) $data['valid'], $src);
        }
        if (!empty($data['country_code'])) {
            $result->add('region_code', $data['country_code'], $src);
        }
        if (!empty($data['country_name'])) {
            $result->add('country_name', $data['country_name'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (!empty($data['line_type'])) {
            $result->add('line_type', $data['line_type'], $src);
        }
        if (!empty($data['location'])) {
            $result->add('region_description', $data['location'], $src);
        }
        if (!empty($data['international_format'])) {
            $result->add('international_format', $data['international_format'], $src);
        }
        if (!empty($data['local_format'])) {
            $result->add('national_format', $data['local_format'], $src);
        }
    }
}
