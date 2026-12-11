<?php

declare(strict_types=1);

namespace CarrierLookup\Tests;

use CarrierLookup\PhoneNormalizer;
use CarrierLookup\Providers\EkataProvider;
use CarrierLookup\Providers\TwilioLookupProvider;
use CarrierLookup\Providers\VonageProvider;
use CarrierLookup\Result\LookupResult;
use PHPUnit\Framework\TestCase;

final class ProviderSkipTest extends TestCase
{
    public function testUnconfiguredProvidersSkipGracefully(): void
    {
        $normalizer = new PhoneNormalizer('US');
        $normalized = $normalizer->normalize('+14155552671');
        $result = new LookupResult();

        $providers = [
            new TwilioLookupProvider(null, null),
            new VonageProvider('', ''),
            new EkataProvider(null),
        ];

        foreach ($providers as $provider) {
            $this->assertFalse($provider->isConfigured());
            $provider->lookup($normalized, $result);
        }

        $this->assertSame([], $result->getProvidersUsed());
        $this->assertNotEmpty($result->getProvidersSkipped());
        $this->assertNull($result->get('caller_name'));
    }
}
