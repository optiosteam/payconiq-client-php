<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\InvalidHeaderException;
use Optios\Payconiq\HeaderChecker\PayconiqJtiChecker;
use PHPUnit\Framework\TestCase;

final class PayconiqJtiCheckerTest extends TestCase
{
    private PayconiqJtiChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new PayconiqJtiChecker();
    }

    public function testCheckHeader(): void
    {
        $this->checker->checkHeader('valid');
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/jti" must be a string.');
        $this->checker->checkHeader(null);
    }

    public function testSupportedHeader(): void
    {
        self::assertSame('https://payconiq.com/jti', $this->checker->supportedHeader());
    }

    public function testProtectedHeaderOnly(): void
    {
        self::assertFalse($this->checker->protectedHeaderOnly());
    }
}
