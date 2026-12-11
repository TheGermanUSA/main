<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/** @see https://veriphone.io/docs */
final class VeriphoneProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'veriphone';
    }

    public function getLabel(): string
    {
        return 'Veriphone';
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

        $url = 'https://api.veriphone.io/v2/verify?' . http_build_query([
            'key' => $this->apiKey,
            'phone' => $normalized['e164'],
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
        if (($data['status'] ?? '') === 'error') {
            $this->fail($result, $data['message'] ?? 'API error');

            return;
        }

        $src = $this->source();
        $result->markProviderUsed($src);
        if (isset($data['phone_valid'])) {
            $result->add('valid', (bool) $data['phone_valid'], $src);
        }
        if (!empty($data['country_code'])) {
            $result->add('region_code', $data['country_code'], $src);
        }
        if (!empty($data['country'])) {
            $result->add('country_name', $data['country'], $src);
        }
        if (!empty($data['phone_type'])) {
            $result->add('line_type', $data['phone_type'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (!empty($data['phone_region'])) {
            $result->add('region_description', $data['phone_region'], $src);
        }
        if (!empty($data['international_number'])) {
            $result->add('international_format', $data['international_number'], $src);
        }
        if (!empty($data['local_number'])) {
            $result->add('national_format', $data['local_number'], $src);
        }
    }
}
