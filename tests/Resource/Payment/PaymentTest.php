<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Payment;

use Carbon\Carbon;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Resource\Payment\Payment;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;
use stdClass;

final class PaymentTest extends TestCase
{
    use MatchesSnapshots;

    public function testPayment(): void
    {
        $obj = new stdClass();
        $obj->paymentId = 'payment-id';
        $obj->createdAt = '2022-01-25';
        $obj->status = 'SUCCEEDED';
        $obj->amount = 10;
        $obj->creditor = new stdClass();
        $obj->creditor->profileId = 'profile-id';
        $obj->creditor->merchantId = 'merchant-id';
        $obj->creditor->name = 'name';
        $obj->creditor->iban = 'iban';
        $obj->debtor = new stdClass();

        $payment = Payment::createFromObject($obj);

        $this->assertSame('payment-id', $payment->getPaymentId());
        $this->assertEquals(new Carbon('2022-01-25'), $payment->getCreatedAt());
        $this->assertNull($payment->getExpiresAt());
        $this->assertSame('EUR', $payment->getCurrency());
        $this->assertSame(PaymentStatus::SUCCEEDED, $payment->getStatus());
        $this->assertEquals(
            [
                'profileId' => 'profile-id',
                'merchantId' => 'merchant-id',
                'name' => 'name',
                'iban' => 'iban',
                'callbackUrl' => null,
            ],
            $payment->getCreditor()->toArray(),
        );
        $this->assertEquals(
            [
                'name' => null,
                'iban' => null,
            ],
            $payment->getDebtor()->toArray(),
        );
        $this->assertSame(10, $payment->getAmount());
        $this->assertNull($payment->getDescription());
        $this->assertNull($payment->getBulkId());
        $this->assertNull($payment->getSelfLink());
        $this->assertNull($payment->getDeepLink());
        $this->assertNull($payment->getQrLink());
        $this->assertNull($payment->getRefundLink());
        $this->assertNull($payment->getCheckoutLink());
        $this->assertNull($payment->getReference());

        $this->assertMatchesJsonSnapshot($payment->toArray());
    }

    public function testExpireAtFromGetSearchAndCallbackResponses(): void
    {
        $payment = Payment::createFromObject((object) [
            'paymentId' => 'payment-id',
            'createdAt' => '2022-01-25T10:00:00Z',
            'expireAt' => '2022-01-25T10:02:00Z',
            'status' => 'PENDING',
            'amount' => 10,
        ]);

        $this->assertEquals(new Carbon('2022-01-25T10:02:00Z'), $payment->getExpiresAt());
    }

    public function testStatusesOnlyUsedWithVoid(): void
    {
        foreach (['PENDING_MERCHANT_ACKNOWLEDGEMENT', 'VOIDED'] as $status) {
            $payment = Payment::createFromObject((object) [
                'paymentId' => 'payment-id',
                'createdAt' => '2022-01-25T10:00:00Z',
                'status' => $status,
                'amount' => 10,
            ]);

            $this->assertSame($status, $payment->getStatus()->value);
        }
    }
}
