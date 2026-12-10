<?php

declare(strict_types=1);

namespace Optios\Payconiq\HeaderChecker;

use Carbon\CarbonImmutable;
use Exception;
use Jose\Component\Checker\HeaderChecker;
use Jose\Component\Checker\InvalidHeaderException;
use Override;

/**
 * @internal used by PayconiqCallbackSignatureVerifier, not part of the public API
 */
final readonly class PayconiqIssuedAtChecker implements HeaderChecker
{
    public const string IAT_FORMAT = 'Y-m-d\TH:i:s.uO';
    private const string HEADER_NAME = 'https://payconiq.com/iat';

    /**
     * How far the iat may be in the future, as Bancontact's clock and ours can differ a little.
     */
    private const int CLOCK_TOLERANCE_SECONDS = 60;

    /**
     * @throws InvalidHeaderException
     */
    #[Override]
    public function checkHeader(mixed $value): void
    {
        $iat = is_string($value) === true ? $this->parse($value) : null;
        if ($iat === null) {
            throw new InvalidHeaderException(
                sprintf('"%s" has an invalid date format', self::HEADER_NAME),
                self::HEADER_NAME,
                $value,
            );
        }

        if ($iat->gt(CarbonImmutable::now('UTC')->addSeconds(self::CLOCK_TOLERANCE_SECONDS))) {
            throw new InvalidHeaderException(
                'The JWT is issued in the future.',
                self::HEADER_NAME,
                $value,
            );
        }
    }

    private function parse(string $value): ?CarbonImmutable
    {
        try {
            // Payconiq unexpectedly changed their format on 2023-08-23 to include nanoseconds, and changed it back on
            // 2023-08-28. PHP doesn't support nanoseconds, so a nanosecond value is trimmed to microseconds.
            if (preg_match('/\.\d{9}(?:Z|\+|-)/', $value) === 1) {
                $position = (int) strpos($value, '.');
                $trimmed = substr($value, 0, $position + 7) . substr($value, $position + 10);

                return CarbonImmutable::createFromFormat(self::IAT_FORMAT, $trimmed);
            }

            return new CarbonImmutable($value);
        } catch (Exception) {
            return null;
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
