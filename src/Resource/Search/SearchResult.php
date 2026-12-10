<?php

declare(strict_types=1);

namespace Optios\Payconiq\Resource\Search;

use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\JsonObject;
use Optios\Payconiq\Resource\Payment\Payment;

final readonly class SearchResult
{
    /**
     * @param list<Payment> $details
     */
    private function __construct(
        private int $size,
        private int $totalPages,
        private int $totalElements,
        private int $number,
        private array $details,
    ) {}

    /**
     * @throws PayconiqInvalidResponseException
     */
    public static function createFromJson(string $json): self
    {
        $result = JsonObject::fromJson($json);

        return new self(
            size: $result->int('size'),
            totalPages: $result->int('totalPages'),
            totalElements: $result->int('totalElements'),
            number: $result->int('number'),
            details: array_map(Payment::fromJsonObject(...), $result->objects('details')),
        );
    }

    /**
     * @return array{size: int, totalPages: int, totalElements: int, number: int, details: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'size' => $this->size,
            'totalPages' => $this->totalPages,
            'totalElements' => $this->totalElements,
            'number' => $this->number,
            'details' => array_map(static fn(Payment $payment): array => $payment->toArray(), $this->details),
        ];
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getTotalPages(): int
    {
        return $this->totalPages;
    }

    public function getTotalElements(): int
    {
        return $this->totalElements;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    /**
     * @return list<Payment>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
