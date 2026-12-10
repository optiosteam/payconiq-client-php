<?php

declare(strict_types=1);

namespace Optios\Payconiq\Resource\Payment;

use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\JsonObject;

final readonly class Creditor
{
    private function __construct(
        private string $profileId,
        private string $merchantId,
        private string $name,
        private string $iban,
        private ?string $callbackUrl,
    ) {}

    /**
     * @internal
     *
     * @throws PayconiqInvalidResponseException
     */
    public static function fromJsonObject(JsonObject $json): self
    {
        return new self(
            profileId: $json->string('profileId'),
            merchantId: $json->string('merchantId'),
            name: $json->string('name'),
            iban: $json->string('iban'),
            callbackUrl: $json->nullableString('callbackUrl'),
        );
    }

    /**
     * @return array{profileId: string, merchantId: string, name: string, iban: string, callbackUrl: string|null}
     */
    public function toArray(): array
    {
        return [
            'profileId' => $this->profileId,
            'merchantId' => $this->merchantId,
            'name' => $this->name,
            'iban' => $this->iban,
            'callbackUrl' => $this->callbackUrl,
        ];
    }

    public function getProfileId(): string
    {
        return $this->profileId;
    }

    public function getMerchantId(): string
    {
        return $this->merchantId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getIban(): string
    {
        return $this->iban;
    }

    public function getCallbackUrl(): ?string
    {
        return $this->callbackUrl;
    }
}
