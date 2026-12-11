<?php

declare(strict_types=1);

namespace CarrierLookup;

use CarrierLookup\Cache\FileCache;
use CarrierLookup\Providers\ConcurrentHttpProviderInterface;
use CarrierLookup\Providers\ConcurrentHttpRunner;
use CarrierLookup\Providers\ProviderInterface;
use CarrierLookup\Result\LookupResult;

/**
 * Orchestrates normalization, local providers, concurrent HTTP enrichment, and caching.
 */
final class PhoneLookupService
{
    private ConcurrentHttpRunner $httpRunner;

    /** @param list<ProviderInterface> $providers */
    public function __construct(
        private readonly PhoneNormalizer $normalizer,
        private readonly array $providers,
        private readonly ?FileCache $cache = null,
        ?ConcurrentHttpRunner $httpRunner = null,
    ) {
        $this->httpRunner = $httpRunner ?? new ConcurrentHttpRunner();
    }

    public function lookup(string $input, bool $bypassCache = false): LookupResult
    {
        $result = new LookupResult();

        try {
            $normalized = $this->normalizer->normalize($input);
        } catch (\InvalidArgumentException $e) {
            return $result->setError($e->getMessage());
        }

        $cacheKey = $normalized['e164'];

        if (!$bypassCache && $this->cache !== null) {
            $cached = $this->cache->get($cacheKey);
            if ($cached !== null) {
                $fromCache = LookupResult::fromArray($cached);
                $fromCache->setFromCache(true);

                return $fromCache;
            }
        }

        $local = [];
        $http = [];
        foreach ($this->providers as $provider) {
            if ($provider instanceof ConcurrentHttpProviderInterface) {
                $http[] = $provider;
            } else {
                $local[] = $provider;
            }
        }

        foreach ($local as $provider) {
            try {
                $provider->lookup($normalized, $result);
            } catch (\Throwable $e) {
                $result->markProviderSkipped($provider->getName(), 'exception: ' . $e->getMessage());
            }
        }

        // Run all configured HTTP providers concurrently via curl_multi.
        $this->httpRunner->run($http, $normalized, $result);

        if ($this->cache !== null && $result->getError() === null) {
            $payload = $result->jsonSerialize();
            $payload['from_cache'] = false;
            $this->cache->set($cacheKey, $payload);
        }

        return $result;
    }

    /** @return list<ProviderInterface> */
    public function getProviders(): array
    {
        return $this->providers;
    }

    public function getNormalizer(): PhoneNormalizer
    {
        return $this->normalizer;
    }
}
