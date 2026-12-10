<?php

declare(strict_types=1);

namespace Optios\Payconiq\Request;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Optios\Payconiq\Enum\PaymentStatus;

final class SearchPayments
{
    private const string SEARCH_DATE_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private CarbonImmutable $from;
    private ?CarbonImmutable $to = null;
    /**
     * @var array<PaymentStatus>
     */
    private array $paymentStatuses = [];
    private ?string $reference = null;

    public function __construct(DateTimeInterface $from)
    {
        $this->setFrom($from);
    }

    public function toArray(): array
    {
        $array = [
            'from' => $this->from->format(self::SEARCH_DATE_FORMAT),
        ];

        if ($this->to !== null) {
            $array['to'] = $this->to->format(self::SEARCH_DATE_FORMAT);
        }

        if ($this->paymentStatuses !== []) {
            $array['paymentStatuses'] = array_map(
                callback: static fn(PaymentStatus $status) => $status->value,
                array: $this->paymentStatuses,
            );
        }

        if ($this->reference !== null && $this->reference !== '') {
            $array['reference'] = $this->reference;
        }

        return $array;
    }

    public function getFrom(): CarbonImmutable
    {
        return $this->from;
    }

    public function setFrom(DateTimeInterface $from): self
    {
        if (($from instanceof CarbonImmutable) === false) {
            $from = new CarbonImmutable($from);
        }

        $this->from = $from->setTimezone('UTC');

        return $this;
    }

    public function getTo(): ?CarbonImmutable
    {
        return $this->to;
    }

    public function setTo(?DateTimeInterface $to): self
    {
        if ($to === null) {
            $this->to = null;

            return $this;
        }

        if (($to instanceof CarbonImmutable) === false) {
            $to = new CarbonImmutable($to);
        }

        $this->to = $to->setTimezone('UTC');

        return $this;
    }

    /**
     * @return array<PaymentStatus>
     */
    public function getPaymentStatuses(): array
    {
        return $this->paymentStatuses;
    }

    /**
     * @param array<PaymentStatus|string> $paymentStatuses
     */
    public function setPaymentStatuses(array $paymentStatuses): self
    {
        $this->paymentStatuses = array_map(
            callback: static fn(PaymentStatus|string $status) => $status instanceof PaymentStatus
                ? $status
                : PaymentStatus::from($status),
            array: $paymentStatuses,
        );
        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }
}
