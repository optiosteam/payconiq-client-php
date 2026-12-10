<?php

declare(strict_types=1);

namespace Optios\Payconiq\HeaderChecker;

use Carbon\CarbonImmutable;
use Exception;
use Jose\Component\Checker\HeaderChecker;
use Jose\Component\Checker\InvalidHeaderException;

final class PayconiqIssuedAtChecker implements HeaderChecker
{
    public const string IAT_FORMAT = 'Y-m-d\TH:i:s.uO';
    private const string HEADER_NAME = 'https://payconiq.com/iat';

    /**
     * How far the iat may be in the future, as Bancontact's clock and ours can differ a little.
     */
    private const int CLOCK_TOLERANCE_SECONDS = 60;

    /**
     * {@inheritdoc}
     * @throws InvalidHeaderException
     */
    public function checkHeader($value): void
    {
        try {
            // Payconiq unexpectedly changed their format on 2023-08-23 to include nanoseconds,
            // Since PHP doesn't support nanoseconds, we're "hacking" it by trimming it to microseconds

            // It seems that on 2023-08-28 Payconiq changed it back to microsecond format, but since we can't trust
            // their api, the regex determines if it's nanosecond or microsecond format and trims when needed

            if (preg_match('/(?:\.)(\d{9})(?:Z|\+|-)/', $value) === 1) { // format with nanoseconds
                $pos = strpos($value, '.');
                $trimmed = substr($value, 0, $pos + 7) . substr($value, $pos + 10);

                $iat = CarbonImmutable::createFromFormat(self::IAT_FORMAT, $trimmed);
            } else {
                $iat = new CarbonImmutable($value);
            }
        } catch (Exception) {
            throw new InvalidHeaderException(
                message: sprintf('"%s" has an invalid date format', self::HEADER_NAME),
                header: self::HEADER_NAME,
                value: $value,
            );
        }

        if ($iat->gt(CarbonImmutable::now('UTC')->addSeconds(self::CLOCK_TOLERANCE_SECONDS))) {
            throw new InvalidHeaderException(
                message: 'The JWT is issued in the future.',
                header: self::HEADER_NAME,
                value: $value,
            );
        }
    }

    public function supportedHeader(): string
    {
        return self::HEADER_NAME;
    }

    public function protectedHeaderOnly(): bool
    {
        return false;
    }
}
