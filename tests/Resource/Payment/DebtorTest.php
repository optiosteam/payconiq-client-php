<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Payment;

use Optios\Payconiq\Resource\JsonObject;
use Optios\Payconiq\Resource\Payment\Debtor;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class DebtorTest extends TestCase
{
    use MatchesSnapshots;

    public function testDebtor(): void
    {
        $debtor = Debtor::fromJsonObject(JsonObject::fromObject((object) []));

        self::assertNull($debtor->getName());
        self::assertNull($debtor->getIban());

        self::assertMatchesJsonSnapshot($debtor->toArray());
    }

    public function testDebtorWithNameAndIban(): void
    {
        $debtor = Debtor::fromJsonObject(JsonObject::fromObject((object) [
            'name' => 'John Doe',
            'iban' => '****1234',
        ]));

        self::assertSame('John Doe', $debtor->getName());
        self::assertSame('****1234', $debtor->getIban());
    }
}
