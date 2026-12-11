<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\PhoneNormalizer;
use CarrierLookup\Result\LookupResult;
use libphonenumber\PhoneNumberToCarrierMapper;
use libphonenumber\PhoneNumberToTimeZonesMapper;
use libphonenumber\PhoneNumberType;
use libphonenumber\geocoding\PhoneNumberOfflineGeocoder;

/**
 * Offline enrichment using giggsey/libphonenumber-for-php local datasets.
 */
final class LocalLibPhoneNumberProvider implements ProviderInterface
{
    private const SOURCE = 'libphonenumber';

    public function __construct(
        private readonly PhoneNormalizer $normalizer,
    ) {
    }

    public function getName(): string
    {
        return self::SOURCE;
    }

    public function getLabel(): string
    {
        return 'libphonenumber (local)';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function lookup(array $normalized, LookupResult $result): void
    {
        $util = $this->normalizer->getUtil();
        $parsed = $normalized['parsed'];
        $locale = 'en';

        $result->markProviderUsed(self::SOURCE);

        $result->add('e164', $normalized['e164'], self::SOURCE);
        $result->add('national_format', $normalized['national'], self::SOURCE);
        $result->add('international_format', $normalized['international'], self::SOURCE);
        $result->add('rfc3966', $normalized['rfc3966'], self::SOURCE);
        $result->add('country_code', $normalized['country_code'], self::SOURCE);
        $result->add('region_code', $normalized['region_code'], self::SOURCE);
        $result->add('national_number', $normalized['national_number'], self::SOURCE);

        $valid = $util->isValidNumber($parsed);
        $result->add('valid', $valid, self::SOURCE);
        $result->add('possible', $util->isPossibleNumber($parsed), self::SOURCE);

        $type = $util->getNumberType($parsed);
        $result->add('number_type', $this->typeName($type), self::SOURCE);
        $result->add('number_type_code', $type, self::SOURCE);

        $geocoder = PhoneNumberOfflineGeocoder::getInstance();
        $description = $geocoder->getDescriptionForNumber($parsed, $locale);
        if ($description !== '') {
            $result->add('region_description', $description, self::SOURCE);
        }

        $carrierMapper = PhoneNumberToCarrierMapper::getInstance();
        $carrier = $carrierMapper->getNameForNumber($parsed, $locale);
        if ($carrier !== '') {
            $result->add('carrier', $carrier, self::SOURCE);
            $result->add(
                'carrier_note',
                'Local carrier data reflects original assignment and may not reflect number portability.',
                self::SOURCE
            );
        }

        $tzMapper = PhoneNumberToTimeZonesMapper::getInstance();
        $timezones = $tzMapper->getTimeZonesForNumber($parsed);
        if ($timezones !== [] && $timezones !== [PhoneNumberToTimeZonesMapper::UNKNOWN_TIMEZONE]) {
            $result->add('timezones', array_values($timezones), self::SOURCE);
        }

        $result->add('line_type', $this->lineTypeFromNumberType($type), self::SOURCE);
    }

    private function typeName(int $type): string
    {
        return match ($type) {
            PhoneNumberType::FIXED_LINE => 'FIXED_LINE',
            PhoneNumberType::MOBILE => 'MOBILE',
            PhoneNumberType::FIXED_LINE_OR_MOBILE => 'FIXED_LINE_OR_MOBILE',
            PhoneNumberType::TOLL_FREE => 'TOLL_FREE',
            PhoneNumberType::PREMIUM_RATE => 'PREMIUM_RATE',
            PhoneNumberType::SHARED_COST => 'SHARED_COST',
            PhoneNumberType::VOIP => 'VOIP',
            PhoneNumberType::PERSONAL_NUMBER => 'PERSONAL_NUMBER',
            PhoneNumberType::PAGER => 'PAGER',
            PhoneNumberType::UAN => 'UAN',
            PhoneNumberType::VOICEMAIL => 'VOICEMAIL',
            default => 'UNKNOWN',
        };
    }

    private function lineTypeFromNumberType(int $type): string
    {
        return match ($type) {
            PhoneNumberType::MOBILE => 'mobile',
            PhoneNumberType::FIXED_LINE => 'landline',
            PhoneNumberType::FIXED_LINE_OR_MOBILE => 'fixed_or_mobile',
            PhoneNumberType::TOLL_FREE => 'toll_free',
            PhoneNumberType::VOIP => 'voip',
            PhoneNumberType::PREMIUM_RATE => 'premium',
            default => 'unknown',
        };
    }
}
