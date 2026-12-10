<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\HeaderChecker;

use Carbon\Carbon;
use Jose\Component\Checker\InvalidHeaderException;
use Optios\Payconiq\HeaderChecker\PayconiqIssuedAtChecker;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class PayconiqIssuedAtCheckerTest extends TestCase
{
    private PayconiqIssuedAtChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checker = new PayconiqIssuedAtChecker();
    }

    #[DoesNotPerformAssertions]
    public function testCheckHeader(): void
    {
        $this->checker->checkHeader('2023-08-25T08:28:21.675129Z');
    }

    #[DoesNotPerformAssertions]
    public function testCheckHeaderNanoSeconds(): void
    {
        $this->checker->checkHeader('2023-08-25T08:28:21.675129286Z');
    }

    #[DoesNotPerformAssertions]
    public function testCheckHeaderNanoSecondsOtherTimeZone(): void
    {
        $this->checker->checkHeader('2023-08-25T08:28:21.675129286+02:00');
    }

    public function testCheckHeaderException(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/iat" has an invalid date format');
        $this->checker->checkHeader('Invalid date');
    }

    public function testCheckHeaderWhenNotString(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('"https://payconiq.com/iat" has an invalid date format');
        $this->checker->checkHeader(1692952101);
    }

    public function testCheckHeaderWhenInFuture(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('The JWT is issued in the future.');
        $this->checker->checkHeader(Carbon::now('UTC')->addSeconds(90)->format(PayconiqIssuedAtChecker::IAT_FORMAT));
    }

    public function testCheckHeaderWhenInFutureOtherFormat(): void
    {
        $this->expectException(InvalidHeaderException::class);
        $this->expectExceptionMessage('The JWT is issued in the future.');
        $this->checker->checkHeader('3023-08-25T08:28:21.675129286Z');
    }

    public function testSupportedHeader(): void
    {
        self::assertSame('https://payconiq.com/iat', $this->checker->supportedHeader());
    }

    public function testProtectedHeaderOnly(): void
    {
        self::assertFalse($this->checker->protectedHeaderOnly());
    }

    #[DoesNotPerformAssertions]
    public function testCheckHeaderWithinClockTolerance(): void
    {
        $this->checker->checkHeader(Carbon::now('UTC')->addSeconds(30)->format(PayconiqIssuedAtChecker::IAT_FORMAT));
    }
}
