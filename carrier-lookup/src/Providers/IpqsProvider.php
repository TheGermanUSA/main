<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * IPQualityScore Phone Number Validation API.
 * May return owner/name fields when licensed — treated as caller_name only from this official API.
 *
 * @see https://www.ipqualityscore.com/documentation/phone-number-validation-api/overview
 */
final class IpqsProvider extends AbstractHttpProvider
{
    public function __construct(private readonly ?string $apiKey)
    {
    }

    protected function source(): string
    {
        return 'ipqs';
    }

    public function getLabel(): string
    {
        return 'IPQualityScore Phone Validation';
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

        $number = ltrim($normalized['e164'], '+');
        $url = sprintf(
            'https://www.ipqualityscore.com/api/json/phone/%s/%s',
            rawurlencode((string) $this->apiKey),
            rawurlencode($number)
        );
        if (!empty($normalized['region_code'])) {
            $url .= '?' . http_build_query(['country' => [$normalized['region_code']]]);
        }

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
            $this->fail($result, $data['message'] ?? 'API error');

            return;
        }

        $src = $this->source();
        $result->markProviderUsed($src);
        if (isset($data['valid'])) {
            $result->add('valid', (bool) $data['valid'], $src);
        }
        if (!empty($data['country'])) {
            $result->add('region_code', $data['country'], $src);
        }
        if (!empty($data['carrier'])) {
            $result->add('carrier', $data['carrier'], $src);
        }
        if (!empty($data['line_type'])) {
            $result->add('line_type', $data['line_type'], $src);
        }
        if (!empty($data['city']) || !empty($data['region'])) {
            $loc = trim(($data['city'] ?? '') . ', ' . ($data['region'] ?? ''), ' ,');
            if ($loc !== '') {
                $result->add('region_description', $loc, $src);
            }
        }
        if (!empty($data['timezone'])) {
            $result->add('timezones', [$data['timezone']], $src);
        }
        if (isset($data['fraud_score'])) {
            $result->add('fraud_score', $data['fraud_score'], $src);
        }
        if (isset($data['VOIP'])) {
            $result->add('is_voip', (bool) $data['VOIP'], $src);
        }
        if (isset($data['prepaid'])) {
            $result->add('is_prepaid', (bool) $data['prepaid'], $src);
        }
        // Licensed owner/name fields only — never scraped.
        if (!empty($data['name'])) {
            $result->add('caller_name', $data['name'], $src);
        } elseif (!empty($data['owner'])) {
            $result->add('caller_name', $data['owner'], $src);
        }
    }
}
