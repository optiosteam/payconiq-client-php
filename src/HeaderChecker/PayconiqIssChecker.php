<?php

declare(strict_types=1);

namespace Optios\Payconiq\HeaderChecker;

use Jose\Component\Checker\HeaderChecker;
use Jose\Component\Checker\InvalidHeaderException;
use Override;

/**
 * @internal used by PayconiqCallbackSignatureVerifier, not part of the public API
 */
final readonly class PayconiqIssChecker implements HeaderChecker
{
    private const string HEADER_NAME = 'https://payconiq.com/iss';
    private const string ISS_VALUE = 'Payconiq';

    /**
     * @throws InvalidHeaderException
     */
    #[Override]
    public function checkHeader(mixed $value): void
    {
        if (is_string($value) === false) {
            throw new InvalidHeaderException(
                sprintf('"%s" must be a string.', self::HEADER_NAME),
                self::HEADER_NAME,
                $value,
            );
        }

        if ($value !== self::ISS_VALUE) {
            throw new InvalidHeaderException(
                sprintf('"%s" should be "%s"', self::HEADER_NAME, self::ISS_VALUE),
                self::HEADER_NAME,
                $value,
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
