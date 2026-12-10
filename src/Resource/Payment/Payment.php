<?php

declare(strict_types=1);

namespace Optios\Payconiq\Resource\Payment;

use Carbon\CarbonImmutable;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Resource\JsonObject;

final readonly class Payment
{
    private function __construct(
        private string $paymentId,
        private CarbonImmutable $createdAt,
        private PaymentStatus $status,
        private int $amount,
        private string $currency,
        private ?CarbonImmutable $expiresAt = null,
        private ?Creditor $creditor = null,
        private ?Debtor $debtor = null,
        private ?string $description = null,
        private ?string $bulkId = null,
        private ?string $selfLink = null,
        private ?string $deepLink = null,
        private ?string $qrLink = null,
        private ?string $refundLink = null,
        private ?string $checkoutLink = null,
        private ?string $reference = null,
    ) {}

    /**
     * For a callback body, or a response from the Bancontact API.
     *
     * @throws PayconiqInvalidResponseException
     */
    public static function createFromJson(string $json): self
    {
        return self::fromJsonObject(JsonObject::fromJson($json));
    }

    /**
     * For a callback body or response that is already decoded, with json_decode() without $associative.
     *
     * @throws PayconiqInvalidResponseException
     */
    public static function createFromObject(object $object): self
    {
        return self::fromJsonObject(JsonObject::fromObject($object));
    }

    /**
     * @internal
     *
     * @throws PayconiqInvalidResponseException
     */
    public static function fromJsonObject(JsonObject $json): self
    {
        $creditor = $json->nullableObject('creditor');
        $debtor = $json->nullableObject('debtor');
        $links = $json->nullableObject('_links');

        return new self(
            paymentId: $json->string('paymentId'),
            createdAt: $json->date('createdAt'),
            status: $json->enum('status', PaymentStatus::class),
            amount: $json->int('amount'),
            currency: $json->nullableString('currency') ?? 'EUR',
            // the create response calls it expiresAt, the get, search and callback responses expireAt
            expiresAt: $json->nullableDate('expiresAt') ?? $json->nullableDate('expireAt'),
            creditor: $creditor !== null ? Creditor::fromJsonObject($creditor) : null,
            debtor: $debtor !== null ? Debtor::fromJsonObject($debtor) : null,
            description: $json->nullableString('description'),
            bulkId: $json->nullableString('bulkId'),
            selfLink: $links?->nullableObject('self')?->nullableString('href'),
            deepLink: $links?->nullableObject('deeplink')?->nullableString('href'),
            qrLink: $links?->nullableObject('qrcode')?->nullableString('href'),
            refundLink: $links?->nullableObject('refund')?->nullableString('href'),
            checkoutLink: $links?->nullableObject('checkout')?->nullableString('href'),
            reference: $json->nullableString('reference'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'paymentId' => $this->paymentId,
            'createdAt' => $this->createdAt->toAtomString(),
            'status' => $this->status->value,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'creditor' => $this->creditor?->toArray(),
            'debtor' => $this->debtor?->toArray(),
            'expiresAt' => $this->expiresAt?->toAtomString(),
            'description' => $this->description,
            'bulkId' => $this->bulkId,
            'selfLink' => $this->selfLink,
            'deepLink' => $this->deepLink,
            'qrLink' => $this->qrLink,
            'refundLink' => $this->refundLink,
            'checkoutLink' => $this->checkoutLink,
            'reference' => $this->reference,
        ];
    }

    public function getPaymentId(): string
    {
        return $this->paymentId;
    }

    public function getCreatedAt(): CarbonImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getExpiresAt(): ?CarbonImmutable
    {
        return $this->expiresAt;
    }

    public function getCreditor(): ?Creditor
    {
        return $this->creditor;
    }

    public function getDebtor(): ?Debtor
    {
        return $this->debtor;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getBulkId(): ?string
    {
        return $this->bulkId;
    }

    public function getSelfLink(): ?string
    {
        return $this->selfLink;
    }

    public function getDeepLink(): ?string
    {
        return $this->deepLink;
    }

    public function getQrLink(): ?string
    {
        return $this->qrLink;
    }

    public function getRefundLink(): ?string
    {
        return $this->refundLink;
    }

    public function getCheckoutLink(): ?string
    {
        return $this->checkoutLink;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }
}
