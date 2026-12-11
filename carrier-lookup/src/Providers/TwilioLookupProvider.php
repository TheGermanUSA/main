<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Twilio Lookup v2 — line type intelligence + caller name (CNAM).
 * Caller/owner name only via Twilio's licensed CNAM product.
 *
 * @see https://www.twilio.com/docs/lookup/v2-api
 */
final class TwilioLookupProvider extends AbstractHttpProvider
{
    public function __construct(
        private readonly ?string $accountSid,
        private readonly ?string $authToken,
    ) {
    }

    protected function source(): string
    {
        return 'twilio';
    }

    public function getLabel(): string
    {
        return 'Twilio Lookup';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->accountSid && (bool) $this->authToken;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }

        $url = sprintf(
            'https://lookups.twilio.com/v2/PhoneNumbers/%s?Fields=line_type_intelligence,caller_name',
            rawurlencode($normalized['e164'])
        );

        return new HttpRequest(
            'GET',
            $url,
            ['Accept' => 'application/json'],
            null,
            $this->accountSid,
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

        if (!empty($data['country_code'])) {
            $result->add('region_code', $data['country_code'], $src);
        }
        if (isset($data['valid'])) {
            $result->add('valid', (bool) $data['valid'], $src);
        }
        if (!empty($data['calling_country_code'])) {
            $result->add('country_code', (int) $data['calling_country_code'], $src);
        }

        $lti = $data['line_type_intelligence'] ?? null;
        if (is_array($lti)) {
            if (!empty($lti['type'])) {
                $result->add('line_type', $lti['type'], $src);
            }
            if (!empty($lti['carrier_name'])) {
                $result->add('carrier', $lti['carrier_name'], $src);
            }
            if (!empty($lti['mobile_country_code'])) {
                $result->add('mcc', $lti['mobile_country_code'], $src);
            }
            if (!empty($lti['mobile_network_code'])) {
                $result->add('mnc', $lti['mobile_network_code'], $src);
            }
        }

        $caller = $data['caller_name'] ?? null;
        if (is_array($caller)) {
            if (!empty($caller['caller_name'])) {
                $result->add('caller_name', $caller['caller_name'], $src);
            }
            if (!empty($caller['caller_type'])) {
                $result->add('caller_type', $caller['caller_type'], $src);
            }
        }
    }
}
