<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Payment;

use Optios\Payconiq\Resource\JsonObject;
use Optios\Payconiq\Resource\Payment\Creditor;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class CreditorTest extends TestCase
{
    use MatchesSnapshots;

    public function testCreditor(): void
    {
        $creditor = Creditor::fromJsonObject(JsonObject::fromObject((object) [
            'profileId' => 'profile-id',
            'merchantId' => 'merchant-id',
            'name' => 'name',
            'iban' => 'iban',
        ]));

        self::assertSame('profile-id', $creditor->getProfileId());
        self::assertSame('merchant-id', $creditor->getMerchantId());
        self::assertSame('name', $creditor->getName());
        self::assertSame('iban', $creditor->getIban());
        self::assertNull($creditor->getCallbackUrl());

        self::assertMatchesJsonSnapshot($creditor->toArray());
    }

    public function testCallbackUrl(): void
    {
        $creditor = Creditor::fromJsonObject(JsonObject::fromObject((object) [
            'profileId' => 'profile-id',
            'merchantId' => 'merchant-id',
            'name' => 'name',
            'iban' => 'iban',
            'callbackUrl' => 'https://example.com/callback',
        ]));

        self::assertSame('https://example.com/callback', $creditor->getCallbackUrl());
    }
}
