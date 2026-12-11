<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Result\LookupResult;

/**
 * Runs ConcurrentHttpProviderInterface adapters in parallel via curl_multi.
 */
final class ConcurrentHttpRunner
{
    /**
     * @param list<ConcurrentHttpProviderInterface> $providers
     * @param array<string, mixed> $normalized
     */
    public function run(array $providers, array $normalized, LookupResult $result): void
    {
        if ($providers === []) {
            return;
        }

        $multi = curl_multi_init();
        if ($multi === false) {
            foreach ($providers as $provider) {
                $provider->lookup($normalized, $result);
            }

            return;
        }

        /** @var array<int, array{provider: ConcurrentHttpProviderInterface, handle: \CurlHandle}> */
        $map = [];

        foreach ($providers as $provider) {
            if (!$provider->isConfigured()) {
                $provider->lookup($normalized, $result);
                continue;
            }

            $request = $provider->buildRequest($normalized, $result);
            if ($request === null) {
                continue;
            }

            $ch = curl_init($request->url);
            if ($ch === false) {
                $result->markProviderSkipped($provider->getName(), 'unable to init curl');
                continue;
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
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_USERAGENT => 'CarrierLookup/1.0',
            ];
            if ($request->body !== null) {
                $opts[CURLOPT_POSTFIELDS] = $request->body;
            }
            if ($request->username !== null) {
                $opts[CURLOPT_USERPWD] = $request->username . ':' . ($request->password ?? '');
            }
            curl_setopt_array($ch, $opts);
            curl_multi_add_handle($multi, $ch);
            $map[(int) $ch] = ['provider' => $provider, 'handle' => $ch];
        }

        if ($map === []) {
            curl_multi_close($multi);

            return;
        }

        $running = null;
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        foreach ($map as $entry) {
            $ch = $entry['handle'];
            $provider = $entry['provider'];
            $body = curl_multi_getcontent($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);

            if ($errno !== 0 || $body === false || $body === null) {
                $result->markProviderSkipped($provider->getName(), 'request failed: ' . ($error ?: 'unknown'));
                continue;
            }

            $json = json_decode($body, true);
            $response = new HttpResponse(
                $statusCode,
                $body,
                is_array($json) ? $json : null,
                null
            );
            $provider->applyResponse($normalized, $result, $response);
        }

        curl_multi_close($multi);
    }
}
