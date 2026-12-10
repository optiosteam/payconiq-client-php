<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\InvalidHeaderException;
use Optios\Payconiq\HeaderChecker\PayconiqSubChecker;
use PHPUnit\Framework\TestCase;

final class PayconiqSubCheckerTest extends TestCase
{
    private PayconiqSubChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new PayconiqSubChecker('abcdef');
    }

    public function testCheckHeader(): void
    {
        $this->checker->checkHeader('abcdef');
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/sub" should match the Payment profile ID');
        $this->checker->checkHeader('fedcba');
    }

    public function testCheckHeaderWhenNotString(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/sub" must be a string.');
        $this->checker->checkHeader([]);
    }

    public function testSupportedHeader(): void
    {
        $this->assertEquals('https://payconiq.com/sub', $this->checker->supportedHeader());
    }

    public function testProtectedHeaderOnly(): void
    {
        $this->assertFalse($this->checker->protectedHeaderOnly());
    }
}
