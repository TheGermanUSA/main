<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Shared helpers for concurrent HTTP enrichment providers.
 */
abstract class AbstractHttpProvider implements ConcurrentHttpProviderInterface
{
    abstract protected function source(): string;

    public function getName(): string
    {
        return $this->source();
    }

    public function lookup(array $normalized, LookupResult $result): void
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped($this->source());

            return;
        }

        $request = $this->buildRequest($normalized, $result);
        if ($request === null) {
            return;
        }

        // Synchronous fallback (used if runner is unavailable).
        $ch = curl_init($request->url);
        if ($ch === false) {
            $result->markProviderSkipped($this->source(), 'unable to init curl');

            return;
        }
        $headerLines = [];
        foreach ($request->headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($request->method),
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT => $request->timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'CarrierLookup/1.0',
        ];
        if ($request->body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $request->body;
        }
        if ($request->username !== null) {
            $opts[CURLOPT_USERPWD] = $request->username . ':' . ($request->password ?? '');
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            $result->markProviderSkipped($this->source(), 'request failed: ' . $error);

            return;
        }
        $json = json_decode($body, true);
        $this->applyResponse($normalized, $result, new HttpResponse(
            $status,
            $body,
            is_array($json) ? $json : null
        ));
    }

    protected function fail(LookupResult $result, string $reason): void
    {
        $result->markProviderSkipped($this->source(), $reason);
    }
}
