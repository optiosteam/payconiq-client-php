<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Search;

use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\Search\SearchResult;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class SearchResultTest extends TestCase
{
    use MatchesSnapshots;

    public function testSearchResult(): void
    {
        $searchResult = SearchResult::createFromJson(<<<'JSON'
            {
                "size": 1,
                "totalPages": 2,
                "totalElements": 3,
                "number": 4,
                "details": [
                    {
                        "paymentId": "new-payment-id",
                        "createdAt": "2022-01-26T00:00:00+00:00",
                        "expireAt": "2022-01-26T00:20:00+00:00",
                        "status": "PENDING",
                        "amount": 20,
                        "currency": "USD",
                        "creditor": {
                            "profileId": "profile-id2",
                            "merchantId": "merchant-id",
                            "name": "name",
                            "iban": "iban"
                        },
                        "debtor": {
                            "name": "name",
                            "iban": "iban"
                        },
                        "description": "desc",
                        "bulkId": "bulk-id",
                        "_links": {
                            "self": {"href": "https://api.bancontact.net/v3/payments/new-payment-id"}
                        }
                    }
                ]
            }
            JSON);

        self::assertSame(1, $searchResult->getSize());
        self::assertSame(2, $searchResult->getTotalPages());
        self::assertSame(3, $searchResult->getTotalElements());
        self::assertSame(4, $searchResult->getNumber());
        self::assertCount(1, $searchResult->getDetails());
        self::assertSame('new-payment-id', $searchResult->getDetails()[0]->getPaymentId());
        self::assertMatchesJsonSnapshot($searchResult->toArray());
    }

    public function testInvalidPaymentInDetails(): void
    {
        $this->expectException(PayconiqInvalidResponseException::class);
        $this->expectExceptionMessage('The field "details.0.paymentId" is missing.');

        SearchResult::createFromJson('{"size": 1, "totalPages": 1, "totalElements": 1, "number": 0, "details": [{"status": "PENDING"}]}');
    }
}
