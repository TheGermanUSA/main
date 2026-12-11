<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/** @see https://numverify.com/documentation */
final class NumverifyProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $accessKey)
    {
    }

    protected function source(): string
    {
        return 'numverify';
    }

    public function getLabel(): string
    {
        return 'Numverify';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->accessKey;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }

        $url = 'https://apilayer.net/api/validate?' . http_build_query([
            'access_key' => $this->accessKey,
            'number' => ltrim($normalized['e164'], '+'),
            'format' => 1,
        ]);

        return new HttpRequest('GET', $url, ['Accept' => 'application/json']);
    }

    public function applyResponse(array $normalized, LookupResult $result, HttpResponse $response): void
    {
        if (!$response->ok()) {
            $this->fail($result, 'HTTP ' . $response->status);

            return;
        }
        $data = $response->json ?? [];
        if (isset($data['success']) && $data['success'] === false) {
            $this->fail($result, $data['error']['info'] ?? 'API error');

            return;
        }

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
        if (!empty($data['location'])) {
            $result->add('region_description', $data['location'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (!empty($data['line_type'])) {
            $result->add('line_type', $data['line_type'], $src);
        }
        if (!empty($data['international_format'])) {
            $result->add('international_format', $data['international_format'], $src);
        }
    }
}
