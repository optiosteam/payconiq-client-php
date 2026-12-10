<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\InvalidHeaderException;
use Optios\Payconiq\HeaderChecker\PayconiqIssChecker;
use PHPUnit\Framework\TestCase;

final class PayconiqIssCheckerTest extends TestCase
{
    private PayconiqIssChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new PayconiqIssChecker();
    }

    public function testCheckHeader(): void
    {
        $this->checker->checkHeader('Payconiq');
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/iss" should be "Payconiq"');
        $this->checker->checkHeader('InvalidPayconiq');
    }

    public function testCheckHeaderWhenNotString(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/iss" must be a string.');
        $this->checker->checkHeader([]);
    }

    public function testSupportedHeader(): void
    {
        $this->assertEquals('https://payconiq.com/iss', $this->checker->supportedHeader());
    }

    public function testProtectedHeaderOnly(): void
    {
        $this->assertFalse($this->checker->protectedHeaderOnly());
    }
}
