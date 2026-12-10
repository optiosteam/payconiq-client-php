<?php

declare(strict_types=1);

namespace Optios\Payconiq\Resource\Payment;

use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\JsonObject;

final readonly class Debtor
{
    private function __construct(
        private ?string $name,
        private ?string $iban,
    ) {}

    /**
     * @internal
     *
     * @throws PayconiqInvalidResponseException
     */
    public static function fromJsonObject(JsonObject $json): self
    {
        return new self(
            name: $json->nullableString('name'),
            iban: $json->nullableString('iban'),
        );
    }

    /**
     * @return array{name: string|null, iban: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'iban' => $this->iban,
        ];
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getIban(): ?string
    {
        return $this->iban;
    }
}
