<?php

declare(strict_types=1);

namespace Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\HeaderChecker;
use Jose\Component\Checker\InvalidHeaderException;
use Override;

final readonly class PayconiqPathChecker implements HeaderChecker
{
    private const string HEADER_NAME = 'https://payconiq.com/path';

    /**
     * @throws InvalidHeaderException
     */
    #[Override]
    public function checkHeader(mixed $value): void
    {
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new InvalidHeaderException(
                message: sprintf('"%s" must be a valid url.', self::HEADER_NAME),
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
