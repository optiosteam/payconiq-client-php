<?php

declare(strict_types=1);

namespace Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\HeaderChecker;
use Jose\Component\Checker\InvalidHeaderException;
use Override;

final readonly class PayconiqSubChecker implements HeaderChecker
{
    private const string HEADER_NAME = 'https://payconiq.com/sub';

    public function __construct(
        private string $paymentProfileId,
    ) {}

    /**
     * @throws InvalidHeaderException
     */
    #[Override]
    public function checkHeader(mixed $value): void
    {
        if (is_string($value) === false) {
            throw new InvalidHeaderException(
                message: sprintf('"%s" must be a string.', self::HEADER_NAME),
                header: self::HEADER_NAME,
                value: $value,
            );
        }

        if ($value !== $this->paymentProfileId) {
            throw new InvalidHeaderException(
                message: sprintf('"%s" should match the Payment profile ID', self::HEADER_NAME),
                header: self::HEADER_NAME,
                value: $value,
            );
        }
    }

    #[Override]
    public function supportedHeader(): string
    {
        return self::HEADER_NAME;
    }

    #[Override]
    public function protectedHeaderOnly(): bool
    {
        return false;
    }
}
