<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Request;

use Carbon\CarbonImmutable;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;
use Optios\Payconiq\Request\SearchPayments;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class SearchPaymentsTest extends TestCase
{
    use MatchesSnapshots;

    public function testSearchPayments(): void
    {
        $searchPayments = new SearchPayments(
            from: new DateTime('2022-01-25'),
            to: new DateTime('2022-01-26'),
            paymentStatuses: [PaymentStatus::EXPIRED, PaymentStatus::CANCELLED],
            reference: 'ref',
        );

        self::assertEquals(new CarbonImmutable('2022-01-25'), $searchPayments->getFrom());
        self::assertEquals(new CarbonImmutable('2022-01-26'), $searchPayments->getTo());
        self::assertSame([PaymentStatus::EXPIRED, PaymentStatus::CANCELLED], $searchPayments->getPaymentStatuses());
        self::assertSame('ref', $searchPayments->getReference());

        self::assertMatchesJsonSnapshot($searchPayments->toArray());
    }

    public function testToArrayLeavesOutFieldsThatAreNotSet(): void
    {
        $searchPayments = new SearchPayments(new DateTime('2022-01-25'), reference: '');

        self::assertNull($searchPayments->getTo());
        self::assertSame([], $searchPayments->getPaymentStatuses());
        self::assertSame(['from' => '2022-01-25T00:00:00.000Z'], $searchPayments->toArray());
    }

    public function testDatesAreSentInUtc(): void
    {
        $searchPayments = new SearchPayments(
            from: new DateTimeImmutable('2022-01-25 00:00:00.123', new DateTimeZone('Europe/Brussels')),
            to: new DateTimeImmutable('2022-07-01 12:00:00', new DateTimeZone('Europe/Brussels')),
        );

        self::assertSame(
            ['from' => '2022-01-24T23:00:00.123Z', 'to' => '2022-07-01T10:00:00.000Z'],
            $searchPayments->toArray(),
        );
    }

    public function testPaymentStatusesWithGapsAreSentAsAList(): void
    {
        // what array_filter() leaves behind
        $searchPayments = new SearchPayments(
            new DateTime('2022-01-25'),
            paymentStatuses: [1 => PaymentStatus::SUCCEEDED, 3 => PaymentStatus::FAILED],
        );

        self::assertSame([PaymentStatus::SUCCEEDED, PaymentStatus::FAILED], $searchPayments->getPaymentStatuses());
        self::assertSame(['SUCCEEDED', 'FAILED'], $searchPayments->toArray()['paymentStatuses']);
    }

    public function testRejectsPaymentStatusesThatAreNotEnumCases(): void
    {
        $this->expectException(PayconiqInvalidArgumentException::class);
        $this->expectExceptionMessage('$paymentStatuses must only contain ' . PaymentStatus::class . '.');

        // @phpstan-ignore argument.type (testing the runtime check for callers without static analysis)
        new SearchPayments(new DateTime('2022-01-25'), paymentStatuses: ['EXPIRED']);
    }
}
