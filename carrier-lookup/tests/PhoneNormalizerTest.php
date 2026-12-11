<?php

declare(strict_types=1);

namespace CarrierLookup\Tests;

use CarrierLookup\PhoneNormalizer;
use PHPUnit\Framework\TestCase;

final class PhoneNormalizerTest extends TestCase
{
    public function testNormalizesUsFormatsToE164(): void
    {
        $n = new PhoneNormalizer('US');
        foreach (['(415) 555-2671', '415-555-2671', '4155552671', '+1 415 555 2671'] as $input) {
            $out = $n->normalize($input);
            $this->assertSame('+14155552671', $out['e164'], $input);
            $this->assertSame(1, $out['country_code']);
            $this->assertSame('US', $out['region_code']);
        }
    }

    public function testNormalizesInternational(): void
    {
        $n = new PhoneNormalizer('US');
        $out = $n->normalize('+44 20 7183 8750');
        $this->assertSame('+442071838750', $out['e164']);
        $this->assertSame(44, $out['country_code']);
        $this->assertSame('GB', $out['region_code']);
    }

    public function testRejectsEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PhoneNormalizer())->normalize('   ');
    }

    public function testRejectsImpossible(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new PhoneNormalizer('US'))->normalize('123');
    }
}
