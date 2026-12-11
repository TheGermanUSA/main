<?php

declare(strict_types=1);

namespace CarrierLookup\Tests;

use CarrierLookup\Result\LookupResult;
use PHPUnit\Framework\TestCase;

final class LookupResultConflictTest extends TestCase
{
    public function testTracksMultipleSourcesAndConflicts(): void
    {
        $r = new LookupResult();
        $r->add('carrier', 'Verizon', 'libphonenumber');
        $r->add('carrier', 'Verizon Wireless', 'twilio');
        $r->add('carrier', 'Verizon', 'nanpa');

        $agg = $r->get('carrier');
        $this->assertNotNull($agg);
        $this->assertSame('Verizon', $agg->primary()?->value);
        $this->assertTrue($agg->hasConflicts());
        $this->assertCount(1, $agg->conflicts());
        $this->assertSame('twilio', $agg->conflicts()[0]->source);

        $json = $r->jsonSerialize();
        $this->assertTrue($json['has_conflicts']);
        $this->assertArrayHasKey('carrier', $json['conflicts']);
        $this->assertCount(3, $json['fields']['carrier']['all_sources']);
    }

    public function testRoundTripFromArray(): void
    {
        $r = new LookupResult();
        $r->add('line_type', 'mobile', 'libphonenumber');
        $r->add('line_type', 'voip', 'telnyx');
        $r->markProviderUsed('libphonenumber');
        $r->markProviderUsed('telnyx');

        $copy = LookupResult::fromArray($r->jsonSerialize());
        $this->assertTrue($copy->get('line_type')?->hasConflicts());
        $this->assertSame(['libphonenumber', 'telnyx'], $copy->getProvidersUsed());
    }
}
