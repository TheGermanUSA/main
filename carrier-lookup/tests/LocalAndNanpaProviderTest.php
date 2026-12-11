<?php

declare(strict_types=1);

namespace CarrierLookup\Tests;

use CarrierLookup\Cache\FileCache;
use CarrierLookup\Data\NanpaDataStore;
use CarrierLookup\PhoneLookupService;
use CarrierLookup\PhoneNormalizer;
use CarrierLookup\Providers\LocalLibPhoneNumberProvider;
use CarrierLookup\Providers\NanpaAssignmentProvider;
use CarrierLookup\Result\LookupResult;
use PHPUnit\Framework\TestCase;

final class LocalAndNanpaProviderTest extends TestCase
{
    public function testLocalProviderFillsCoreFields(): void
    {
        $normalizer = new PhoneNormalizer('US');
        $provider = new LocalLibPhoneNumberProvider($normalizer);
        $normalized = $normalizer->normalize('+16502530000');
        $result = new LookupResult();
        $provider->lookup($normalized, $result);

        $this->assertSame('+16502530000', $result->get('e164')?->primary()?->value);
        $this->assertTrue((bool) $result->get('valid')?->primary()?->value);
        $this->assertSame('US', $result->get('region_code')?->primary()?->value);
        $this->assertNotNull($result->get('number_type')?->primary()?->value);
        $this->assertContains('libphonenumber', $result->getProvidersUsed());
    }

    public function testNanpaAssignmentFromFixtures(): void
    {
        $fixtureDir = __DIR__ . '/fixtures';
        $tmp = sys_get_temp_dir() . '/cl-nanpa-' . uniqid('', true);
        mkdir($tmp);
        copy($fixtureDir . '/nanpa_npa_nxx.json', $tmp . '/nanpa_npa_nxx.json');
        copy($fixtureDir . '/nanpa_npa.json', $tmp . '/nanpa_npa.json');

        $store = new NanpaDataStore($tmp);
        $provider = new NanpaAssignmentProvider($store);
        $this->assertTrue($provider->isConfigured());

        $normalizer = new PhoneNormalizer('US');
        $normalized = $normalizer->normalize('+16502530000');
        $result = new LookupResult();
        $provider->lookup($normalized, $result);

        $this->assertSame('650', $result->get('npa')?->primary()?->value);
        $this->assertSame('253', $result->get('nxx')?->primary()?->value);
        $this->assertSame('CELLCO PARTNERSHIP DBA VERIZON WIRELESS', $result->get('carrier')?->primary()?->value);
        $this->assertSame('MT VIEW', $result->get('rate_center')?->primary()?->value);
        $this->assertSame('6664', $result->get('ocn')?->primary()?->value);

        foreach (glob($tmp . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmp);
    }

    public function testServiceCachesResults(): void
    {
        $cacheDir = sys_get_temp_dir() . '/cl-cache-' . uniqid('', true);
        mkdir($cacheDir);
        $normalizer = new PhoneNormalizer('US');
        $service = new PhoneLookupService(
            $normalizer,
            [new LocalLibPhoneNumberProvider($normalizer)],
            new FileCache($cacheDir, 3600)
        );

        $first = $service->lookup('+14155552671');
        $this->assertFalse($first->isFromCache());
        $second = $service->lookup('+14155552671');
        $this->assertTrue($second->isFromCache());
        $this->assertSame('+14155552671', $second->get('e164')?->primary()?->value);

        foreach (glob($cacheDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($cacheDir);
    }

    public function testInvalidNumberReturnsError(): void
    {
        $normalizer = new PhoneNormalizer('US');
        $service = new PhoneLookupService($normalizer, [new LocalLibPhoneNumberProvider($normalizer)]);
        $result = $service->lookup('not-a-number');
        $this->assertNotNull($result->getError());
        $this->assertFalse($result->jsonSerialize()['ok']);
    }
}
