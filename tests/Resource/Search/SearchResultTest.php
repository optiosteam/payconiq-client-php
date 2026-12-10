<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource\Search;

use GuzzleHttp\Psr7\Response;
use Optios\Payconiq\Resource\Search\SearchResult;
use PHPUnit\Framework\TestCase;
use Spatie\Snapshots\MatchesSnapshots;

final class SearchResultTest extends TestCase
{
    use MatchesSnapshots;

    public function testSearchResult(): void
    {
        $searchResult = SearchResult::createFromResponse(new Response(200, [], json_encode([
            'details' => [
                json_decode(
                    '{
    "paymentId": "new-payment-id",
    "createdAt": "2022-01-26T00:00:00+00:00",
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
    "expiresAt": "2022-01-26T00:00:00+00:00",
    "description": "desc",
    "bulkId": "bulk-id",
    "selfLink": "some-uri",
    "deepLink": "some-uri",
    "qrLink": "some-uri",
    "refundLink": "some-uri"
}',
                    true,
                ),
            ],
            'size' => 1,
            'totalPages' => 2,
            'totalElements' => 3,
            'number' => 4,
        ])));

        $this->assertSame(1, $searchResult->getSize());
        $this->assertSame(2, $searchResult->getTotalPages());
        $this->assertSame(3, $searchResult->getTotalElements());
        $this->assertSame(4, $searchResult->getNumber());
        $this->assertMatchesJsonSnapshot($searchResult->toArray());
    }
}
