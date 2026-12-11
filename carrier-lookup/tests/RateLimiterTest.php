<?php

declare(strict_types=1);

namespace CarrierLookup\Tests;

use CarrierLookup\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cl-rate-' . uniqid('', true);
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
    }

    public function testAllowsUntilLimitThenBlocks(): void
    {
        $limiter = new RateLimiter($this->dir, 3, 60);
        $this->assertTrue($limiter->attempt('a')['allowed']);
        $this->assertTrue($limiter->attempt('a')['allowed']);
        $this->assertTrue($limiter->attempt('a')['allowed']);
        $blocked = $limiter->attempt('a');
        $this->assertFalse($blocked['allowed']);
        $this->assertGreaterThan(0, $blocked['retry_after']);
    }

    public function testSeparateIdentifiers(): void
    {
        $limiter = new RateLimiter($this->dir, 1, 60);
        $this->assertTrue($limiter->attempt('one')['allowed']);
        $this->assertTrue($limiter->attempt('two')['allowed']);
        $this->assertFalse($limiter->attempt('one')['allowed']);
    }
}
