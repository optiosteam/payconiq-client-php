<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Exception;

use Optios\Payconiq\Exception\PayconiqApiException;
use PHPUnit\Framework\TestCase;

final class PayconiqApiExceptionTest extends TestCase
{
    public function testException(): void
    {
        $exception = new PayconiqApiException(
            payconiqMessage: 'a message',
            payconiqCode: 'code',
            traceId: 'trace-id',
            spanId: 'span-id',
        );

        $this->assertSame('a message', $exception->getPayconiqMessage());
        $this->assertSame('code', $exception->getPayconiqCode());
        $this->assertSame('trace-id', $exception->getTraceId());
        $this->assertSame('span-id', $exception->getSpanId());
        $this->assertTrue($exception->isUseProd());
    }
}
