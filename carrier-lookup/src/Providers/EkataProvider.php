<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Ekata (formerly Whitepages Pro) Phone Intelligence — licensed identity/CNAM-style data.
 *
 * @see https://ekata.com/developer-portal/
 */
final class EkataProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'ekata';
    }

    public function getLabel(): string
    {
        return 'Ekata / Whitepages Pro';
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

        $url = 'https://api.ekata.com/3.1/phone?' . http_build_query([
            'api_key' => $this->apiKey,
            'phone' => $normalized['e164'],
        ]);

        return new HttpRequest('GET', $url, [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $this->apiKey,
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

        if (isset($data['is_valid'])) {
            $result->add('valid', (bool) $data['is_valid'], $src);
        }
        if (!empty($data['country_code'])) {
            $result->add('region_code', $data['country_code'], $src);
        }
        if (!empty($data['line_type'])) {
            $result->add('line_type', $data['line_type'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (!empty($data['belongs_to']['name'])) {
            $result->add('caller_name', $data['belongs_to']['name'], $src);
        } elseif (!empty($data['owner_name'])) {
            $result->add('caller_name', $data['owner_name'], $src);
        } elseif (!empty($data['belongs_to'][0]['name'])) {
            $result->add('caller_name', $data['belongs_to'][0]['name'], $src);
        }
        if (!empty($data['current_address']['city'])) {
            $city = $data['current_address']['city'];
            $state = $data['current_address']['state_code'] ?? '';
            $result->add('region_description', trim($city . ', ' . $state, ' ,'), $src);
        }
        if (isset($data['is_prepaid'])) {
            $result->add('is_prepaid', (bool) $data['is_prepaid'], $src);
        }
    }
}
