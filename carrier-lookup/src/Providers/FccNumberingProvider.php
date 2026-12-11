<?php

declare(strict_types=1);

namespace CarrierLookup\Providers;

use CarrierLookup\Data\NanpaDataStore;
use CarrierLookup\Result\LookupResult;

/**
 * FCC numbering context for US numbers.
 *
 * The FCC designates NANPA for NANP administration; live NPA-NXX assignment
 * data is consumed via the NANPA public files (see NanpaAssignmentProvider).
 * This provider attaches FCC/NANP policy metadata and links — it does not
 * scrape FCC web apps.
 *
 * @see https://www.fcc.gov/north-american-numbering-plan
 * @see https://www.fcc.gov/general/numbering-resources
 */
final class FccNumberingProvider implements ProviderInterface
{
    private const SOURCE = 'fcc';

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
        return 'FCC numbering resources (metadata)';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function lookup(array $normalized, LookupResult $result): void
    {
        if ((int) $normalized['country_code'] !== 1) {
            $result->markProviderSkipped(self::SOURCE, 'not a NANP (+1) number');

            return;
        }

        $region = $normalized['region_code'] ?? null;
        // US territories / US only for FCC jurisdiction note.
        $usRegions = ['US', 'PR', 'VI', 'GU', 'AS', 'MP'];
        if ($region !== null && !in_array($region, $usRegions, true)) {
            $result->markProviderSkipped(self::SOURCE, 'outside FCC NANP jurisdiction (e.g. Canada uses CRTC/CNA)');

            return;
        }

        $result->markProviderUsed(self::SOURCE);
        $result->add(
            'numbering_authority',
            'FCC (NANP administration via NANPA)',
            self::SOURCE
        );
        $result->add(
            'numbering_authority_url',
            'https://www.fcc.gov/north-american-numbering-plan',
            self::SOURCE
        );
        $result->add(
            'numbering_data_note',
            'Authoritative US NPA-NXX assignment downloads are published by NANPA; NPAC portability data requires licensed access. This tool uses NANPA public files when synced locally.',
            self::SOURCE
        );

        $national = preg_replace('/\D/', '', $normalized['national_number']) ?? '';
        if (strlen($national) >= 3 && $this->store->isAvailable()) {
            $npa = substr($national, 0, 3);
            $meta = $this->store->lookupNpa($npa);
            if ($meta !== null && !empty($meta['location'])) {
                $result->add('fcc_npa_location', $meta['location'], self::SOURCE);
            }
        }
    }
}
