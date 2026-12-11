<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Trestle Phone Intelligence / Validation — licensed caller identity when included in plan.
 *
 * @see https://docs.trestleiq.com/api-reference/phone-validation-api
 */
final class TrestleProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'trestle';
    }

    public function getLabel(): string
    {
        return 'Trestle Phone Intel';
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

        $url = 'https://api.trestleiq.com/3.0/phone_intel?' . http_build_query([
            'phone' => $normalized['e164'],
        ]);

        return new HttpRequest('GET', $url, [
            'Accept' => 'application/json',
            'x-api-key' => (string) $this->apiKey,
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
        if (!empty($data['country_name'])) {
            $result->add('country_name', $data['country_name'], $src);
        }
        if (!empty($data['line_type'])) {
            $result->add('line_type', $data['line_type'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (isset($data['is_prepaid'])) {
            $result->add('is_prepaid', (bool) $data['is_prepaid'], $src);
        }
        if (isset($data['activity_score'])) {
            $result->add('activity_score', $data['activity_score'], $src);
        }
        // Licensed identity add-ons only.
        if (!empty($data['name'])) {
            $result->add('caller_name', $data['name'], $src);
        } elseif (!empty($data['belongs_to']['name'])) {
            $result->add('caller_name', $data['belongs_to']['name'], $src);
        } elseif (!empty($data['owner_name'])) {
            $result->add('caller_name', $data['owner_name'], $src);
        }
    }
}
