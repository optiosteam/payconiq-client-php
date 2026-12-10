<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Exception;

use Optios\Payconiq\Exception\PayconiqApiException;
use PHPUnit\Framework\TestCase;

final class PayconiqApiExceptionTest extends TestCase
{
    public function testFromResponse(): void
    {
        $exception = PayconiqApiException::fromResponse(
            'POST',
            '/payments',
            statusCode: 422,
            body: '{"code":"INVALID_AMOUNT","message":"The amount is too low","traceId":"trace-id","spanId":"span-id"}',
        );

        self::assertSame(
            'Bancontact answered HTTP 422 to POST /payments: The amount is too low (INVALID_AMOUNT)',
            $exception->getMessage(),
        );
        self::assertSame(422, $exception->getCode());
        self::assertSame(422, $exception->getStatusCode());
        self::assertSame('INVALID_AMOUNT', $exception->getPayconiqCode());
        self::assertSame('The amount is too low', $exception->getPayconiqMessage());
        self::assertSame('trace-id', $exception->getTraceId());
        self::assertSame('span-id', $exception->getSpanId());
    }

    public function testFromResponseWithoutJsonBody(): void
    {
        $exception = PayconiqApiException::fromResponse('GET', '/payments/payment-id', statusCode: 503, body: 'Service Unavailable');

        self::assertSame('Bancontact answered HTTP 503 to GET /payments/payment-id', $exception->getMessage());
        self::assertSame(503, $exception->getStatusCode());
        self::assertNull($exception->getPayconiqCode());
        self::assertNull($exception->getPayconiqMessage());
        self::assertNull($exception->getTraceId());
        self::assertNull($exception->getSpanId());
    }

    public function testFromResponseKeepsOnlyScalarFields(): void
    {
        $exception = PayconiqApiException::fromResponse(
            'GET',
            '/payments/payment-id',
            statusCode: 400,
            body: '{"code":1001,"message":{"text":"nested"},"traceId":null}',
        );

        self::assertSame('1001', $exception->getPayconiqCode());
        self::assertNull($exception->getPayconiqMessage());
        self::assertNull($exception->getTraceId());
    }
}
