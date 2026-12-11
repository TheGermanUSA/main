<?php

declare(strict_types=1);

namespace CarrierLookup;

use CarrierLookup\Cache\FileCache;
use CarrierLookup\Data\NanpaDataStore;
use CarrierLookup\Data\NationalNumberingStore;
use CarrierLookup\Providers\AbstractApiProvider;
use CarrierLookup\Providers\BandwidthProvider;
use CarrierLookup\Providers\CrtcCnaProvider;
use CarrierLookup\Providers\EkataProvider;
use CarrierLookup\Providers\FccNumberingProvider;
use CarrierLookup\Providers\IpqsProvider;
use CarrierLookup\Providers\LocalLibPhoneNumberProvider;
use CarrierLookup\Providers\NanpaAssignmentProvider;
use CarrierLookup\Providers\NanpPortabilityProvider;
use CarrierLookup\Providers\NumLookupApiProvider;
use CarrierLookup\Providers\NumverifyProvider;
use CarrierLookup\Providers\OfcomNumberingProvider;
use CarrierLookup\Providers\PlivoProvider;
use CarrierLookup\Providers\TelnyxProvider;
use CarrierLookup\Providers\TrestleProvider;
use CarrierLookup\Providers\TwilioLookupProvider;
use CarrierLookup\Providers\VeriphoneProvider;
use CarrierLookup\Providers\VonageProvider;
use Dotenv\Dotenv;

final class Bootstrap
{
    private static bool $booted = false;

    public static function boot(?string $basePath = null): void
    {
        if (self::$booted) {
            return;
        }

        $basePath ??= dirname(__DIR__);
        if (is_file($basePath . '/.env')) {
            Dotenv::createImmutable($basePath)->safeLoad();
        }
        self::$booted = true;
    }

    public static function env(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }

    public static function createLookupService(?string $basePath = null): PhoneLookupService
    {
        $basePath ??= dirname(__DIR__);
        self::boot($basePath);

        $defaultRegion = self::env('DEFAULT_REGION', 'US') ?? 'US';
        $ttl = (int) (self::env('CACHE_TTL', '86400') ?? '86400');
        $dataDir = $basePath . '/var/data';

        $normalizer = new PhoneNormalizer($defaultRegion);
        $cache = new FileCache($basePath . '/var/cache', $ttl);
        $nanpa = new NanpaDataStore($dataDir);
        $national = new NationalNumberingStore($dataDir);

        // Local / offline first, then concurrent commercial + licensed HTTP adapters.
        $providers = [
            new LocalLibPhoneNumberProvider($normalizer),
            new NanpaAssignmentProvider($nanpa),
            new FccNumberingProvider($nanpa),
            new CrtcCnaProvider($national),
            new OfcomNumberingProvider($national),
            new TwilioLookupProvider(
                self::env('TWILIO_ACCOUNT_SID'),
                self::env('TWILIO_AUTH_TOKEN'),
            ),
            new NumverifyProvider(self::env('NUMVERIFY_ACCESS_KEY')),
            new TelnyxProvider(self::env('TELNYX_API_KEY')),
            new VonageProvider(
                self::env('VONAGE_API_KEY'),
                self::env('VONAGE_API_SECRET'),
            ),
            new PlivoProvider(
                self::env('PLIVO_AUTH_ID'),
                self::env('PLIVO_AUTH_TOKEN'),
            ),
            new BandwidthProvider(
                self::env('BANDWIDTH_ACCOUNT_ID'),
                self::env('BANDWIDTH_API_USER'),
                self::env('BANDWIDTH_API_PASSWORD'),
            ),
            new AbstractApiProvider(self::env('ABSTRACTAPI_API_KEY')),
            new VeriphoneProvider(self::env('VERIPHONE_API_KEY')),
            new NumLookupApiProvider(self::env('NUMLOOKUPAPI_API_KEY')),
            new IpqsProvider(self::env('IPQS_API_KEY')),
            new EkataProvider(self::env('EKATA_API_KEY')),
            new TrestleProvider(self::env('TRESTLE_API_KEY')),
            new NanpPortabilityProvider(
                self::env('NANP_PORTABILITY_API_URL'),
                self::env('NANP_PORTABILITY_API_KEY'),
            ),
        ];

        return new PhoneLookupService($normalizer, $providers, $cache);
    }

    public static function createRateLimiter(?string $basePath = null): RateLimiter
    {
        $basePath ??= dirname(__DIR__);
        self::boot($basePath);

        $max = (int) (self::env('RATE_LIMIT_MAX', '60') ?? '60');
        $window = (int) (self::env('RATE_LIMIT_WINDOW', '60') ?? '60');

        return new RateLimiter($basePath . '/var/rate-limit', $max, $window);
    }
}
