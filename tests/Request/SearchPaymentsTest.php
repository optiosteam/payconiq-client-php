<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Request;

use Carbon\Carbon;
use DateTime;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Request\SearchPayments;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class SearchPaymentsTest extends TestCase
{
    use MatchesSnapshots;

    public function testSearchPayments(): void
    {
        $searchPayments = new SearchPayments(new DateTime('2022-01-25'));

        $this->assertEquals(new Carbon('2022-01-25'), $searchPayments->getFrom());

        $this->assertNull($searchPayments->getTo());
        $searchPayments->setTo(new DateTime('2022-01-26'));
        $this->assertEquals(new Carbon('2022-01-26'), $searchPayments->getTo());

        $this->assertEmpty($searchPayments->getPaymentStatuses());
        $searchPayments->setPaymentStatuses([PaymentStatus::EXPIRED, PaymentStatus::CANCELLED]);
        $this->assertEquals([PaymentStatus::EXPIRED, PaymentStatus::CANCELLED], $searchPayments->getPaymentStatuses());

        $this->assertNull($searchPayments->getReference());
        $searchPayments->setReference('ref');
        $this->assertEquals('ref', $searchPayments->getReference());

        $this->assertMatchesJsonSnapshot($searchPayments->toArray());
    }

    public function testSetFromAfterConstruction(): void
    {
        $searchPayments = new SearchPayments(new DateTime('2022-01-25'));
        $searchPayments->setFrom(new DateTime('2022-01-20'));

        $this->assertEquals(new Carbon('2022-01-20'), $searchPayments->getFrom());
    }
}
