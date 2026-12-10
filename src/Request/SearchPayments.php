<?php

declare(strict_types=1);

namespace Optios\Payconiq\Request;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;

final readonly class SearchPayments
{
    private const string DATE_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private CarbonImmutable $from;
    private ?CarbonImmutable $to;

    /**
     * @var list<PaymentStatus>
     */
    private array $paymentStatuses;

    /**
     * @param array<PaymentStatus> $paymentStatuses
     *
     * @throws PayconiqInvalidArgumentException
     */
    public function __construct(
        DateTimeInterface $from,
        ?DateTimeInterface $to = null,
        array $paymentStatuses = [],
        private ?string $reference = null,
    ) {
        foreach ($paymentStatuses as $status) {
            if (($status instanceof PaymentStatus) === false) {
                throw new PayconiqInvalidArgumentException(sprintf('$paymentStatuses must only contain %s.', PaymentStatus::class));
            }
        }

        // a list, so it is sent as a JSON array, also after array_filter()
        $this->paymentStatuses = array_values($paymentStatuses);
        $this->from = CarbonImmutable::instance($from)->utc();
        $this->to = $to !== null ? CarbonImmutable::instance($to)->utc() : null;
    }

    /**
     * @return array<string, string|list<string>> the fields that are set
     */
    public function toArray(): array
    {
        $array = [
            'from' => $this->from->format(self::DATE_FORMAT),
        ];

        if ($this->to !== null) {
            $array['to'] = $this->to->format(self::DATE_FORMAT);
        }

        if ($this->paymentStatuses !== []) {
            $array['paymentStatuses'] = array_map(static fn(PaymentStatus $status): string => $status->value, $this->paymentStatuses);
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

    public function getTo(): ?CarbonImmutable
    {
        return $this->to;
    }

    /**
     * @return list<PaymentStatus>
     */
    public function getPaymentStatuses(): array
    {
        return $this->paymentStatuses;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }
}
