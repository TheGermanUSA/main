<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Data\NationalNumberingStore;
use CarrierLookup\Result\LookupResult;

/**
 * UK Ofcom telephone number block allocation lookup.
 * Public downloads: https://www.ofcom.org.uk/phones-and-broadband/phone-numbers/numbering-data
 */
final class OfcomNumberingProvider implements ProviderInterface
{
    private const SOURCE = 'ofcom';

    public function __construct(
        private readonly NationalNumberingStore $store,
    ) {
    }

    public function getName(): string
    {
        return self::SOURCE;
    }

    public function getLabel(): string
    {
        return 'Ofcom UK numbering data (local)';
    }

    public function isConfigured(): bool
    {
        return $this->store->hasOfcom();
    }

    public function lookup(array $normalized, LookupResult $result): void
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped(self::SOURCE, 'local Ofcom data not synced — run bin/sync-public-data.php');

            return;
        }

        if ((int) $normalized['country_code'] !== 44) {
            $result->markProviderSkipped(self::SOURCE, 'not a UK (+44) number');

            return;
        }

        $national = preg_replace('/\D/', '', $normalized['national_number']) ?? '';
        $row = $this->store->lookupOfcom($national);
        if ($row === null) {
            $result->markProviderSkipped(self::SOURCE, 'no matching Ofcom block');

            return;
        }

        $result->markProviderUsed(self::SOURCE);
        if (!empty($row['status'])) {
            $result->add('numbering_block_status', $row['status'], self::SOURCE);
        }
        if (!empty($row['communications_provider'])) {
            $result->add('carrier', $row['communications_provider'], self::SOURCE);
            $result->add('assigned_company', $row['communications_provider'], self::SOURCE);
        }
        if (!empty($row['digit_length'])) {
            $result->add('national_digit_length', $row['digit_length'], self::SOURCE);
        }
        if (!empty($row['notes'])) {
            $result->add('numbering_notes', $row['notes'], self::SOURCE);
        }
        if (!empty($row['prefix'])) {
            $result->add('numbering_prefix', $row['prefix'], self::SOURCE);
        }
    }
}
