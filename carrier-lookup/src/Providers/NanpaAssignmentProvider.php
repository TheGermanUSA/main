<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Data\NanpaDataStore;
use CarrierLookup\Result\LookupResult;

/**
 * Offline NANPA NPA / NPA-NXX assignment lookup (carrier/OCN/rate center).
 * Requires local data from bin/sync-public-data.php.
 */
final class NanpaAssignmentProvider implements ProviderInterface
{
    private const SOURCE = 'nanpa';

    public function __construct(
        private readonly NanpaDataStore $store,
    ) {
    }

    public function getName(): string
    {
        return self::SOURCE;
    }

    public function getLabel(): string
    {
        return 'NANPA NPA-NXX assignments (local)';
    }

    public function isConfigured(): bool
    {
        return $this->store->isAvailable();
    }

    public function lookup(array $normalized, LookupResult $result): void
    {
        if (!$this->isConfigured()) {
            $result->markProviderSkipped(self::SOURCE, 'local NANPA data not synced — run bin/sync-public-data.php');

            return;
        }

        if ((int) $normalized['country_code'] !== 1) {
            $result->markProviderSkipped(self::SOURCE, 'not a NANP (+1) number');

            return;
        }

        $national = preg_replace('/\D/', '', $normalized['national_number']) ?? '';
        if (strlen($national) < 6) {
            $result->markProviderSkipped(self::SOURCE, 'national number too short for NPA-NXX');

            return;
        }

        $npa = substr($national, 0, 3);
        $nxx = substr($national, 3, 3);

        $result->markProviderUsed(self::SOURCE);
        $result->add('npa', $npa, self::SOURCE);
        $result->add('nxx', $nxx, self::SOURCE);

        $npaMeta = $this->store->lookupNpa($npa);
        if ($npaMeta !== null) {
            if (!empty($npaMeta['location'])) {
                $result->add('npa_location', $npaMeta['location'], self::SOURCE);
            }
            if (!empty($npaMeta['country'])) {
                $result->add('npa_country', $npaMeta['country'], self::SOURCE);
            }
            if (!empty($npaMeta['timezone'])) {
                $result->add('npa_timezone', $npaMeta['timezone'], self::SOURCE);
            }
            if (isset($npaMeta['in_service'])) {
                $result->add('npa_in_service', $npaMeta['in_service'], self::SOURCE);
            }
        }

        $nxxRow = $this->store->lookupNpaNxx($npa, $nxx);
        if ($nxxRow === null) {
            $result->add('nanpa_nxx_status', 'not_found_in_utilized_codes', self::SOURCE);

            return;
        }

        if (!empty($nxxRow['company'])) {
            $result->add('carrier', $nxxRow['company'], self::SOURCE);
            $result->add('assigned_company', $nxxRow['company'], self::SOURCE);
        }
        if (!empty($nxxRow['ocn'])) {
            $result->add('ocn', $nxxRow['ocn'], self::SOURCE);
        }
        if (!empty($nxxRow['rate_center'])) {
            $result->add('rate_center', $nxxRow['rate_center'], self::SOURCE);
        }
        if (!empty($nxxRow['state'])) {
            $result->add('rate_center_state', $nxxRow['state'], self::SOURCE);
        }
        if (!empty($nxxRow['use'])) {
            $result->add('co_code_use', $nxxRow['use'], self::SOURCE);
        }

        $result->add(
            'carrier_note',
            'NANPA CO-code data shows the original block assignee, not necessarily the current serving carrier after porting.',
            self::SOURCE
        );
    }
}
