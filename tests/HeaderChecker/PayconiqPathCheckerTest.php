<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\InvalidHeaderException;
use Optios\Payconiq\HeaderChecker\PayconiqPathChecker;
use PHPUnit\Framework\TestCase;

final class PayconiqPathCheckerTest extends TestCase
{
    private PayconiqPathChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new PayconiqPathChecker();
    }

    public function testCheckHeader(): void
    {
        $this->checker->checkHeader('http://url.be');
        $this->checker->checkHeader('https://url.be');
        $this->expectException(InvalidHeaderException::class);
        $this->checker->checkHeader('invalid-url');
    }

    public function testSupportedHeader(): void
    {
        $this->assertEquals('https://payconiq.com/path', $this->checker->supportedHeader());
    }

    public function testProtectedHeaderOnly(): void
    {
        $this->assertFalse($this->checker->protectedHeaderOnly());
    }
}
