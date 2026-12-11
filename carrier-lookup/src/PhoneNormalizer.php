<?php

declare(strict_types=1);

namespace CarrierLookup;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Parse and normalize phone numbers into E.164 and related formats.
 */
final class PhoneNormalizer
{
    private PhoneNumberUtil $util;

    public function __construct(
        private readonly string $defaultRegion = 'US',
    ) {
        $this->util = PhoneNumberUtil::getInstance();
    }

    /**
     * @return array{
     *   e164: string,
     *   national: string,
     *   international: string,
     *   rfc3966: string,
     *   country_code: int,
     *   region_code: ?string,
     *   national_number: string,
     *   parsed: PhoneNumber
     * }
     *
     * @throws \InvalidArgumentException
     */
    public function normalize(string $input): array
    {
        $cleaned = trim($input);
        if ($cleaned === '') {
            throw new \InvalidArgumentException('Phone number is required.');
        }

        // Strip common decorative characters while keeping leading +
        $cleaned = preg_replace('/[\s().\-]/', '', $cleaned) ?? $cleaned;

        try {
            $parsed = $this->util->parse($cleaned, $this->defaultRegion);
        } catch (NumberParseException $e) {
            throw new \InvalidArgumentException('Unable to parse phone number: ' . $e->getMessage(), 0, $e);
        }

        if (!$this->util->isPossibleNumber($parsed)) {
            throw new \InvalidArgumentException('Phone number is not a possible number.');
        }

        $e164 = $this->util->format($parsed, PhoneNumberFormat::E164);
        $region = $this->util->getRegionCodeForNumber($parsed);

        return [
            'e164' => $e164,
            'national' => $this->util->format($parsed, PhoneNumberFormat::NATIONAL),
            'international' => $this->util->format($parsed, PhoneNumberFormat::INTERNATIONAL),
            'rfc3966' => $this->util->format($parsed, PhoneNumberFormat::RFC3966),
            'country_code' => $parsed->getCountryCode() ?? 0,
            'region_code' => $region,
            'national_number' => (string) $parsed->getNationalNumber(),
            'parsed' => $parsed,
        ];
    }

    public function getUtil(): PhoneNumberUtil
    {
        return $this->util;
    }

    public function getDefaultRegion(): string
    {
        return $this->defaultRegion;
    }
}
