<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Request;

use Optios\Payconiq\Request\RequestPayment;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class RequestPaymentTest extends TestCase
{
    use MatchesSnapshots;

    public function testRequestPayment(): void
    {
        $requestPayment = new RequestPayment(
            amount: 1,
            callbackUrl: 'some-uri',
            reference: 'ref',
            description: 'description',
            bulkId: 'bulk-id',
            posId: 'posId',
            shopId: 'shop-id',
            shopName: 'shop-name',
            returnUrl: 'some-uri',
        );

        self::assertSame(1, $requestPayment->getAmount());
        self::assertSame('EUR', $requestPayment->getCurrency());
        self::assertSame('some-uri', $requestPayment->getCallbackUrl());
        self::assertSame('ref', $requestPayment->getReference());
        self::assertSame('description', $requestPayment->getDescription());
        self::assertSame('bulk-id', $requestPayment->getBulkId());
        self::assertSame('posId', $requestPayment->getPosId());
        self::assertSame('shop-id', $requestPayment->getShopId());
        self::assertSame('shop-name', $requestPayment->getShopName());
        self::assertSame('some-uri', $requestPayment->getReturnUrl());

        self::assertMatchesJsonSnapshot($requestPayment->toArray());
    }

    public function testToArrayLeavesOutFieldsThatAreNotSet(): void
    {
        $requestPayment = new RequestPayment(amount: 250, currency: 'USD', reference: '');

        self::assertSame(['amount' => 250, 'currency' => 'USD'], $requestPayment->toArray());
    }
}
