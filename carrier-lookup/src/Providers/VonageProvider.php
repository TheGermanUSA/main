<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Vonage (Nexmo) Number Insight — Standard level (carrier + porting where available).
 *
 * @see https://developer.vonage.com/en/api/number-insight
 */
final class VonageProvider extends AbstractHttpProvider
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $apiSecret,
    ) {
    }

    protected function source(): string
    {
        return 'vonage';
    }

    public function getLabel(): string
    {
        return 'Vonage Number Insight';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->apiKey && (bool) $this->apiSecret;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }

        $url = 'https://api.nexmo.com/ni/standard/json?' . http_build_query([
            'api_key' => $this->apiKey,
            'api_secret' => $this->apiSecret,
            'number' => ltrim($normalized['e164'], '+'),
        ]);

        return new HttpRequest('GET', $url, ['Accept' => 'application/json']);
    }

    public function applyResponse(array $normalized, LookupResult $result, HttpResponse $response): void
    {
        if ($response->json === null) {
            $this->fail($result, 'HTTP ' . $response->status);

            return;
        }
        $data = $response->json;
        if (isset($data['status']) && (int) $data['status'] !== 0) {
            $this->fail($result, $data['status_message'] ?? ('status ' . $data['status']));

            return;
        }

        $src = $this->source();
        $result->markProviderUsed($src);
        if (!empty($data['country_code'])) {
            $result->add('region_code', $data['country_code'], $src);
        }
        if (!empty($data['country_name'])) {
            $result->add('country_name', $data['country_name'], $src);
        }
        if (isset($data['valid_number'])) {
            $result->add('valid', $data['valid_number'] === 'valid' || $data['valid_number'] === true, $src);
        }
        if (!empty($data['current_carrier']['name'])) {
            $result->add('carrier', $data['current_carrier']['name'], $src);
        } elseif (!empty($data['original_carrier']['name'])) {
            $result->add('carrier', $data['original_carrier']['name'], $src);
        }
        if (!empty($data['current_carrier']['network_type'])) {
            $result->add('line_type', $data['current_carrier']['network_type'], $src);
        }
        if (!empty($data['original_carrier']['name'])) {
            $result->add('original_carrier', $data['original_carrier']['name'], $src);
        }
        if (isset($data['ported'])) {
            $result->add('ported', $data['ported'] === 'ported' || $data['ported'] === true, $src);
        }
        if (!empty($data['caller_name'])) {
            $result->add('caller_name', $data['caller_name'], $src);
        }
        if (!empty($data['caller_type'])) {
            $result->add('caller_type', $data['caller_type'], $src);
        }
    }
}
