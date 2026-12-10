<?php

declare(strict_types=1);

namespace Optios\Payconiq\Request;

final readonly class RequestPayment
{
    /**
     * @param int $amount in euro cents
     * @param string|null $posId for a static QR code sticker, together with $shopId and $shopName
     * @param string|null $returnUrl for the online checkout flow
     */
    public function __construct(
        private int $amount,
        private string $currency = 'EUR',
        private ?string $callbackUrl = null,
        private ?string $reference = null,
        private ?string $description = null,
        private ?string $bulkId = null,
        private ?string $posId = null,
        private ?string $shopId = null,
        private ?string $shopName = null,
        private ?string $returnUrl = null,
    ) {}

    /**
     * @return array<string, int|string> the fields that are set
     */
    public function toArray(): array
    {
        return array_filter(
            [
                'amount' => $this->amount,
                'currency' => $this->currency,
                'callbackUrl' => $this->callbackUrl,
                'reference' => $this->reference,
                'description' => $this->description,
                'bulkId' => $this->bulkId,
                'posId' => $this->posId,
                'shopId' => $this->shopId,
                'shopName' => $this->shopName,
                'returnUrl' => $this->returnUrl,
            ],
            static fn(int|string|null $value): bool => $value !== null && $value !== '',
        );
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCallbackUrl(): ?string
    {
        return $this->callbackUrl;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getBulkId(): ?string
    {
        return $this->bulkId;
    }

    public function getPosId(): ?string
    {
        return $this->posId;
    }

    public function getShopId(): ?string
    {
        return $this->shopId;
    }

    public function getShopName(): ?string
    {
        return $this->shopName;
    }

    public function getReturnUrl(): ?string
    {
        return $this->returnUrl;
    }
}
