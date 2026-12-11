<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Bandwidth Phone Number Lookup / LN Lookup API.
 *
 * @see https://dev.bandwidth.com/docs/numbers/guides/phoneNumberLookup/
 */
final class BandwidthProvider extends AbstractHttpProvider
{
    public function __construct(
        private readonly ?string $accountId,
        private readonly ?string $apiUser,
        private readonly ?string $apiPassword,
    ) {
    }

    protected function source(): string
    {
        return 'bandwidth';
    }

    public function getLabel(): string
    {
        return 'Bandwidth Phone Number Lookup';
    }

    public function isConfigured(): bool
    {
        return (bool) $this->accountId && (bool) $this->apiUser && (bool) $this->apiPassword;
    }

    public function buildRequest(array $normalized, LookupResult $result): ?HttpRequest
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return null;
        }

        $url = sprintf(
            'https://numbers.bandwidth.com/api/v2/accounts/%s/phoneNumberLookup',
            rawurlencode((string) $this->accountId)
        );
        $body = json_encode(['phoneNumbers' => [$normalized['e164']]]);

        return new HttpRequest(
            'POST',
            $url,
            [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
            $body === false ? null : $body,
            $this->apiUser,
            $this->apiPassword
        );
    }

    public function applyResponse(array $normalized, LookupResult $result, HttpResponse $response): void
    {
        // Bandwidth lookup is async in some plans; also accept sync-style payloads.
        if ($response->json === null) {
            $this->fail($result, 'HTTP ' . $response->status);

            return;
        }
        $data = $response->json;
        $src = $this->source();

        // Async request accepted
        if (!empty($data['requestId']) && empty($data['phoneNumbers']) && empty($data['data'])) {
            $result->markProviderUsed($src);
            $result->add('bandwidth_request_id', $data['requestId'], $src);
            $result->add(
                'bandwidth_note',
                'Lookup accepted asynchronously; poll Bandwidth for results using the request id.',
                $src
            );

            return;
        }

        $rows = $data['phoneNumbers'] ?? $data['data'] ?? [$data];
        if (!is_array($rows)) {
            $this->fail($result, 'unexpected response shape');

            return;
        }
        $row = is_array($rows[0] ?? null) ? $rows[0] : $rows;
        $result->markProviderUsed($src);

        if (!empty($row['lineType'])) {
            $result->add('line_type', $row['lineType'], $src);
        }
        if (!empty($row['carrier']['name']) || !empty($row['providerName'])) {
            $result->add('carrier', $row['carrier']['name'] ?? $row['providerName'], $src);
        }
        if (!empty($row['country'])) {
            $result->add('region_code', $row['country'], $src);
        }
        if (isset($row['portable'])) {
            $result->add('ported', (bool) $row['portable'], $src);
        }
    }
}
