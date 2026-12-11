<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * AbstractAPI Phone Intelligence / Phone Validation.
 *
 * @see https://docs.abstractapi.com/phone-validation
 * @see https://docs.abstractapi.com/api/phone-intelligence
 */
final class AbstractApiProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'abstractapi';
    }

    public function getLabel(): string
    {
        return 'AbstractAPI Phone';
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

        // Phone Validation endpoint (widely available); intelligence fields merge when present.
        $url = 'https://phonevalidation.abstractapi.com/v1/?' . http_build_query([
            'api_key' => $this->apiKey,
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
        $src = $this->source();
        $result->markProviderUsed($src);

        if (isset($data['valid'])) {
            $result->add('valid', (bool) $data['valid'], $src);
        }
        if (!empty($data['country']['code'])) {
            $result->add('region_code', $data['country']['code'], $src);
        }
        if (!empty($data['country']['name'])) {
            $result->add('country_name', $data['country']['name'], $src);
        }
        if (!empty($data['location'])) {
            $result->add('region_description', $data['location'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (!empty($data['type'])) {
            $result->add('line_type', $data['type'], $src);
        }
        if (!empty($data['format']['international'])) {
            $result->add('international_format', $data['format']['international'], $src);
        }
        if (!empty($data['format']['national'])) {
            $result->add('national_format', $data['format']['national'], $src);
        }
    }
}
