<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Payment;

use Carbon\CarbonImmutable;
use Iterator;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\Payment\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class PaymentTest extends TestCase
{
    use MatchesSnapshots;

    public function testPayment(): void
    {
        $payment = Payment::createFromObject((object) [
            'paymentId' => 'payment-id',
            'createdAt' => '2022-01-25',
            'status' => 'SUCCEEDED',
            'amount' => 10,
            'creditor' => (object) [
                'profileId' => 'profile-id',
                'merchantId' => 'merchant-id',
                'name' => 'name',
                'iban' => 'iban',
            ],
            'debtor' => (object) [],
        ]);

        self::assertSame('payment-id', $payment->getPaymentId());
        self::assertEquals(new CarbonImmutable('2022-01-25'), $payment->getCreatedAt());
        self::assertNull($payment->getExpiresAt());
        self::assertSame('EUR', $payment->getCurrency());
        self::assertSame(PaymentStatus::SUCCEEDED, $payment->getStatus());
        self::assertSame('profile-id', $payment->getCreditor()?->getProfileId());
        self::assertNull($payment->getDebtor()?->getName());
        self::assertSame(10, $payment->getAmount());
        self::assertNull($payment->getDescription());
        self::assertNull($payment->getBulkId());
        self::assertNull($payment->getSelfLink());
        self::assertNull($payment->getDeepLink());
        self::assertNull($payment->getQrLink());
        self::assertNull($payment->getRefundLink());
        self::assertNull($payment->getCheckoutLink());
        self::assertNull($payment->getReference());

        self::assertMatchesJsonSnapshot($payment->toArray());
    }

    public function testCreateFromJson(): void
    {
        $payment = Payment::createFromJson(<<<'JSON'
            {
                "paymentId": "payment-id",
                "createdAt": "2022-01-25T10:00:00.000Z",
                "expiresAt": "2022-01-25T10:20:00.000Z",
                "status": "PENDING",
                "amount": 1000,
                "currency": "EUR",
                "description": "desc",
                "reference": "ref",
                "bulkId": "bulk-id",
                "_links": {
                    "self": {"href": "https://api.bancontact.net/v3/payments/payment-id"},
                    "deeplink": {"href": "https://payconiq.com/pay/2/payment-id"},
                    "qrcode": {"href": "https://qrcodegenerator.api.bancontact.net/qrcode?c=payment-id"},
                    "refund": {"href": "https://api.bancontact.net/v3/payments/payment-id/refunds"},
                    "checkout": {"href": "https://checkout.bancontact.net/payment-id"}
                }
            }
            JSON);

        self::assertSame('payment-id', $payment->getPaymentId());
        self::assertEquals(new CarbonImmutable('2022-01-25T10:00:00Z'), $payment->getCreatedAt());
        self::assertEquals(new CarbonImmutable('2022-01-25T10:20:00Z'), $payment->getExpiresAt());
        self::assertSame(PaymentStatus::PENDING, $payment->getStatus());
        self::assertSame(1000, $payment->getAmount());
        self::assertSame('desc', $payment->getDescription());
        self::assertSame('ref', $payment->getReference());
        self::assertSame('bulk-id', $payment->getBulkId());
        self::assertNull($payment->getCreditor());
        self::assertNull($payment->getDebtor());
        self::assertSame('https://api.bancontact.net/v3/payments/payment-id', $payment->getSelfLink());
        self::assertSame('https://payconiq.com/pay/2/payment-id', $payment->getDeepLink());
        self::assertSame('https://qrcodegenerator.api.bancontact.net/qrcode?c=payment-id', $payment->getQrLink());
        self::assertSame('https://api.bancontact.net/v3/payments/payment-id/refunds', $payment->getRefundLink());
        self::assertSame('https://checkout.bancontact.net/payment-id', $payment->getCheckoutLink());
    }

    /**
     * The create response calls it expiresAt, the get, search and callback responses expireAt.
     */
    #[DataProvider('expiresAtKeyProvider')]
    public function testExpiresAt(string $key): void
    {
        $payment = Payment::createFromObject((object) [
            'paymentId' => 'payment-id',
            'createdAt' => '2022-01-25T10:00:00Z',
            $key => '2022-01-25T10:02:00Z',
            'status' => 'PENDING',
            'amount' => 10,
        ]);

        self::assertEquals(new CarbonImmutable('2022-01-25T10:02:00Z'), $payment->getExpiresAt());
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function expiresAtKeyProvider(): Iterator
    {
        yield 'create response' => ['expiresAt'];
        yield 'get, search and callback responses' => ['expireAt'];
    }

    #[DataProvider('voidStatusProvider')]
    public function testStatusesOnlyUsedWithVoid(PaymentStatus $status): void
    {
        $payment = Payment::createFromObject((object) [
            'paymentId' => 'payment-id',
            'createdAt' => '2022-01-25T10:00:00Z',
            'status' => $status->value,
            'amount' => 10,
        ]);

        self::assertSame($status, $payment->getStatus());
    }

    /**
     * @return Iterator<string, array{PaymentStatus}>
     */
    public static function voidStatusProvider(): Iterator
    {
        yield 'pending merchant acknowledgement' => [PaymentStatus::PENDING_MERCHANT_ACKNOWLEDGEMENT];
        yield 'voided' => [PaymentStatus::VOIDED];
    }

    #[DataProvider('invalidJsonProvider')]
    public function testCreateFromJsonRejectsInvalidPayments(string $json, string $message): void
    {
        $this->expectException(PayconiqInvalidResponseException::class);
        $this->expectExceptionMessage($message);

        Payment::createFromJson($json);
    }

    /**
     * @return Iterator<string, array{string, string}>
     */
    public static function invalidJsonProvider(): Iterator
    {
        yield 'invalid JSON' => ['<html>Bad gateway</html>', 'The body is not valid JSON.'];
        yield 'unknown status' => [
            '{"paymentId": "payment-id", "createdAt": "2022-01-25T10:00:00Z", "status": "NEW", "amount": 10}',
            'The field "status" has the unknown value "NEW".',
        ];
        yield 'missing required field' => [
            '{"paymentId": "payment-id", "status": "PENDING", "amount": 10}',
            'The field "createdAt" is missing.',
        ];
        yield 'invalid creditor' => [
            '{"paymentId": "payment-id", "createdAt": "2022-01-25T10:00:00Z", "status": "PENDING", "amount": 10, "creditor": {"profileId": "profile-id"}}',
            'The field "creditor.merchantId" is missing.',
        ];
    }

    public function testCreateFromObjectRejectsInvalidPayments(): void
    {
        $this->expectException(PayconiqInvalidResponseException::class);
        $this->expectExceptionMessage('The field "amount" is not an integer.');

        Payment::createFromObject((object) [
            'paymentId' => 'payment-id',
            'createdAt' => '2022-01-25T10:00:00Z',
            'status' => 'PENDING',
            'amount' => '10.5',
        ]);
    }
}
