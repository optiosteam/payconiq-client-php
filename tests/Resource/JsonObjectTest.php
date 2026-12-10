<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Resource;

use Carbon\CarbonImmutable;
use Closure;
use Iterator;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\JsonObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonObjectTest extends TestCase
{
    public function testStringAcceptsScalars(): void
    {
        $json = JsonObject::fromJson('{"string": "abc", "int": 12, "float": 1.5}');

        self::assertSame('abc', $json->string('string'));
        self::assertSame('12', $json->string('int'));
        self::assertSame('1.5', $json->string('float'));
    }

    public function testIntAcceptsDigitStrings(): void
    {
        $json = JsonObject::fromJson('{"int": 12, "digits": "1000", "negative": "-5"}');

        self::assertSame(12, $json->int('int'));
        self::assertSame(1000, $json->int('digits'));
        self::assertSame(-5, $json->int('negative'));
    }

    public function testEnum(): void
    {
        $json = JsonObject::fromJson('{"status": "SUCCEEDED"}');

        self::assertSame(PaymentStatus::SUCCEEDED, $json->enum('status', PaymentStatus::class));
    }

    public function testDate(): void
    {
        $json = JsonObject::fromJson('{"createdAt": "2022-01-25T10:00:00.000Z"}');

        self::assertEquals(new CarbonImmutable('2022-01-25T10:00:00Z'), $json->date('createdAt'));
    }

    public function testNullableFieldsAreNullWhenMissingNullOrEmpty(): void
    {
        $json = JsonObject::fromJson('{"string": null, "date": ""}');

        self::assertNull($json->nullableString('string'));
        self::assertNull($json->nullableString('missing'));
        self::assertNull($json->nullableDate('date'));
        self::assertNull($json->nullableDate('missing'));
        self::assertNull($json->nullableObject('missing'));
        self::assertSame([], $json->objects('missing'));
    }

    public function testNestedObjectsAndLists(): void
    {
        $json = JsonObject::fromJson('{"creditor": {"name": "name"}, "details": [{"paymentId": "a"}, {"paymentId": "b"}]}');

        self::assertSame('name', $json->nullableObject('creditor')?->string('name'));
        self::assertSame(
            ['a', 'b'],
            array_map(static fn(JsonObject $detail): string => $detail->string('paymentId'), $json->objects('details')),
        );
    }

    public function testFromObject(): void
    {
        self::assertSame('abc', JsonObject::fromObject((object) ['string' => 'abc'])->string('string'));
    }

    /**
     * @param Closure(): mixed $read
     */
    #[DataProvider('invalidProvider')]
    public function testInvalid(Closure $read, string $message): void
    {
        $this->expectException(PayconiqInvalidResponseException::class);
        $this->expectExceptionMessage($message);

        $read();
    }

    /**
     * @return Iterator<string, array{Closure(): mixed, string}>
     */
    public static function invalidProvider(): Iterator
    {
        yield 'invalid JSON' => [static fn(): JsonObject => JsonObject::fromJson('{'), 'The body is not valid JSON.'];
        yield 'JSON that is not an object' => [static fn(): JsonObject => JsonObject::fromJson('[]'), 'The body is not a JSON object.'];
        yield 'missing string' => [
            static fn(): string => JsonObject::fromJson('{}')->string('name'),
            'The field "name" is missing.',
        ];
        yield 'string of the wrong type' => [
            static fn(): string => JsonObject::fromJson('{"name": true}')->string('name'),
            'The field "name" is not a string.',
        ];
        yield 'missing int' => [
            static fn(): int => JsonObject::fromJson('{}')->int('amount'),
            'The field "amount" is missing.',
        ];
        yield 'int of the wrong type' => [
            static fn(): int => JsonObject::fromJson('{"amount": 10.5}')->int('amount'),
            'The field "amount" is not an integer.',
        ];
        yield 'missing enum' => [
            static fn(): PaymentStatus => JsonObject::fromJson('{}')->enum('status', PaymentStatus::class),
            'The field "status" is missing.',
        ];
        yield 'unknown enum value in a list item' => [
            static fn(): array => array_map(
                static fn(JsonObject $detail): PaymentStatus => $detail->enum('status', PaymentStatus::class),
                JsonObject::fromJson('{"details": [{"status": "PENDING"}, {"status": "NEW"}]}')->objects('details'),
            ),
            'The field "details.1.status" has the unknown value "NEW".',
        ];
        yield 'missing date' => [
            static fn(): CarbonImmutable => JsonObject::fromJson('{}')->date('createdAt'),
            'The field "createdAt" is missing.',
        ];
        yield 'invalid date' => [
            static fn(): CarbonImmutable => JsonObject::fromJson('{"createdAt": "yesterday-ish"}')->date('createdAt'),
            'The field "createdAt" is not a date.',
        ];
        yield 'object of the wrong type' => [
            static fn(): ?JsonObject => JsonObject::fromJson('{"creditor": "name"}')->nullableObject('creditor'),
            'The field "creditor" is not an object.',
        ];
        yield 'list of the wrong type' => [
            static fn(): array => JsonObject::fromJson('{"details": "none"}')->objects('details'),
            'The field "details" is not a list.',
        ];
        yield 'list item of the wrong type' => [
            static fn(): array => JsonObject::fromJson('{"details": [{}, "none"]}')->objects('details'),
            'The field "details.1" is not an object.',
        ];
        yield 'field in a nested object' => [
            static fn(): ?string => JsonObject::fromJson('{"_links": {"self": {"href": []}}}')
                ->nullableObject('_links')?->nullableObject('self')?->nullableString('href'),
            'The field "_links.self.href" is not a string.',
        ];
        yield 'field in a list item' => [
            static fn(): array => array_map(
                static fn(JsonObject $detail): string => $detail->string('paymentId'),
                JsonObject::fromJson('{"details": [{"paymentId": "a"}, {}]}')->objects('details'),
            ),
            'The field "details.1.paymentId" is missing.',
        ];
    }
}
