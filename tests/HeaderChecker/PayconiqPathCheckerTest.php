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
        $this->expectExceptionMessage('"https://payconiq.com/path" must be a valid url.');
        $this->checker->checkHeader('invalid-url');
    }

    public function testSupportedHeader(): void
    {
        self::assertSame('https://payconiq.com/path', $this->checker->supportedHeader());
    }

    public function testProtectedHeaderOnly(): void
    {
        self::assertFalse($this->checker->protectedHeaderOnly());
    }
}
