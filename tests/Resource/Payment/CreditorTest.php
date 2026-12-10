<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Payment;

use Optios\Payconiq\Resource\Payment\Creditor;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;
use stdClass;

final class CreditorTest extends TestCase
{
    use MatchesSnapshots;

    public function testCreditor(): void
    {
        $obj = new stdClass();
        $obj->profileId = 'profile-id';
        $obj->merchantId = 'merchant-id';
        $obj->name = 'name';
        $obj->iban = 'iban';

        $creditor = Creditor::createFromObject($obj);

        $this->assertSame('profile-id', $creditor->getProfileId());
        $this->assertSame('merchant-id', $creditor->getMerchantId());
        $this->assertSame('name', $creditor->getName());
        $this->assertSame('iban', $creditor->getIban());
        $this->assertNull($creditor->getCallbackUrl());

        $this->assertMatchesJsonSnapshot($creditor->toArray());
    }
}
