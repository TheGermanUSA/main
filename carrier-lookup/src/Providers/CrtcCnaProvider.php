<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Data\NationalNumberingStore;
use CarrierLookup\Result\LookupResult;

/**
 * Canadian Numbering Administrator (CNA / CRTC) CO-code status lookup.
 * Public CSV downloads: https://cnac.ca/data/COCodeStatus_ALL.zip
 */
final class CrtcCnaProvider implements ProviderInterface
{
    private const SOURCE = 'crtc_cna';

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
        return 'CRTC / CNA CO-code status (local)';
    }

    public function isConfigured(): bool
    {
        return $this->store->hasCrtc();
    }

    public function lookup(array $normalized, LookupResult $result): void
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped(self::SOURCE, 'local CNA data not synced — run bin/sync-public-data.php');

            return;
        }

        if ((int) $normalized['country_code'] !== 1 || ($normalized['region_code'] ?? '') !== 'CA') {
            // Still try NANP Canadian NPAs when region is unknown but we have data.
            if ((int) $normalized['country_code'] !== 1) {
                $result->markProviderSkipped(self::SOURCE, 'not a NANP (+1) number');

                return;
            }
        }

        $national = preg_replace('/\D/', '', $normalized['national_number']) ?? '';
        if (strlen($national) < 6) {
            $result->markProviderSkipped(self::SOURCE, 'national number too short');

            return;
        }

        $npa = substr($national, 0, 3);
        $nxx = substr($national, 3, 3);
        $row = $this->store->lookupCrtcNpaNxx($npa, $nxx);
        if ($row === null) {
            $result->markProviderSkipped(self::SOURCE, 'NPA-NXX not in CNA dataset');

            return;
        }

        $result->markProviderUsed(self::SOURCE);
        if (!empty($row['company'])) {
            $result->add('carrier', $row['company'], self::SOURCE);
            $result->add('assigned_company', $row['company'], self::SOURCE);
        }
        if (!empty($row['ocn'])) {
            $result->add('ocn', $row['ocn'], self::SOURCE);
        }
        if (!empty($row['status'])) {
            $result->add('co_code_status', $row['status'], self::SOURCE);
        }
        if (!empty($row['rate_center'])) {
            $result->add('rate_center', $row['rate_center'], self::SOURCE);
        }
        if (!empty($row['province'])) {
            $result->add('rate_center_state', $row['province'], self::SOURCE);
        }
    }
}
