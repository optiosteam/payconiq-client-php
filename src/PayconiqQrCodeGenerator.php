<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use InvalidArgumentException;
use League\Uri\Http;
use League\Uri\Modifier;
use Optios\Payconiq\Enum\QrImageColor;
use Optios\Payconiq\Enum\QrImageFormat;
use Optios\Payconiq\Enum\QrImageSize;

class PayconiqQrCodeGenerator
{
    public const QRCODE_GENERATOR_URL = 'https://qrcodegenerator.api.bancontact.net/qrcode';

    public const LOCATION_URL_SCHEME_STATIC = 'https://pay.bancontact.net/l/1/';
    public const LOCATION_URL_SCHEME_METADATA = 'https://pay.bancontact.net/t/1/';

    /**
     * Used for customizing QR links returned in the Payment.
     * Optios\Payconiq\Resource\Payment\Payment->getQrLink()
     * e.g. https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F38e150xxxxxxxxxxa0efe45
     *
     * Used for:
     * - On a display (https://docs.bancontactpro.com/guides/instore/ondisplay052025v4)
     * - Online sales (https://docs.bancontactpro.com/guides/online/onlinesales)
     *
     * @param QrImageColor $color Deprecated since 2.3 and will be removed in 3.0
     */
    public static function customizePaymentQrLink(
        string $qrLink,
        QrImageFormat $format = QrImageFormat::PNG,
        QrImageSize $size = QrImageSize::SMALL,
        QrImageColor $color = QrImageColor::MAGENTA,
    ): string {
        if (func_num_args() > 3) {
            self::deprecateColorArgument(__METHOD__);
        }

        return self::addImageParameters($qrLink, $format, $size, $color);
    }

    private static function addImageParameters(
        string $qrLink,
        QrImageFormat $format,
        QrImageSize $size,
        QrImageColor $color,
    ): string {
        return (string) Modifier::wrap(Http::new($qrLink))
            ->mergeQueryParameters([
                'f' => $format->value,
                's' => $size->value,
                'cl' => $color->value,
            ])
            ->unwrap();
    }

    /**
     * Used for:
     * - Static QR code (https://docs.bancontactpro.com/guides/instore/staticqr052025v4)
     *
     * @param QrImageColor $color Deprecated since 2.3 and will be removed in 3.0
     */
    public static function generateStaticQRCodeLink(
        string $paymentProfileId,
        string $posId,
        QrImageFormat $format = QrImageFormat::PNG,
        QrImageSize $size = QrImageSize::SMALL,
        QrImageColor $color = QrImageColor::MAGENTA,
    ): string {
        if (func_num_args() > 4) {
            self::deprecateColorArgument(__METHOD__);
        }

        $urlPayload = self::LOCATION_URL_SCHEME_STATIC . $paymentProfileId . '/' . $posId;

        $uri = Modifier::wrap(Http::new(self::QRCODE_GENERATOR_URL))
            ->mergeQueryParameters(['c' => $urlPayload])
            ->unwrap();

        return self::addImageParameters((string) $uri, $format, $size, $color);
    }

    /**
     * Used for:
     * - On a receipt (https://docs.bancontactpro.com/guides/instore/receipt052025v4)
     * - Invoice (https://docs.bancontactpro.com/guides/invoice/invoice052025v4)
     * - Top up (https://docs.bancontactpro.com/guides/online/topup052025v4)
     *
     * @param QrImageColor $color Deprecated since 2.3 and will be removed in 3.0
     */
    public static function generateQRCodeWithMetadata(
        string $paymentProfileId,
        ?string $description,
        ?int $amount,
        ?string $reference,
        QrImageFormat $format = QrImageFormat::PNG,
        QrImageSize $size = QrImageSize::SMALL,
        QrImageColor $color = QrImageColor::MAGENTA,
    ): string {
        if (func_num_args() > 6) {
            self::deprecateColorArgument(__METHOD__);
        }

        $payloadUri = Http::new(self::LOCATION_URL_SCHEME_METADATA . $paymentProfileId);

        $query = self::metadataQuery($description, $amount, $reference);
        if ($query !== []) {
            $payloadUri = Modifier::wrap($payloadUri)->mergeQueryParameters($query)->unwrap();
        }

        $uri = Modifier::wrap(Http::new(self::QRCODE_GENERATOR_URL))
            ->mergeQueryParameters(['c' => (string) $payloadUri])
            ->unwrap();

        return self::addImageParameters((string) $uri, $format, $size, $color);
    }

    /**
     * @return array<string, string|int> the D (description), A (amount) and R (reference) parameters that are set
     *
     * @throws InvalidArgumentException
     *
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    private static function metadataQuery(?string $description, ?int $amount, ?string $reference): array
    {
        $query = [];
        if ($description !== null && $description !== '') {
            if (strlen($description) > 35) {
                throw new InvalidArgumentException('Description max length is 35 characters');
            }

            $query['D'] = $description;
        }

        if ($amount !== null) {
            if ($amount < 1 || $amount > 999999) {
                throw new InvalidArgumentException('Amount must be between 1 - 999999 Euro cents');
            }

            $query['A'] = $amount;
        }

        if ($reference !== null && $reference !== '') {
            if (strlen($reference) > 35) {
                throw new InvalidArgumentException('Reference max length is 35 characters');
            }

            $query['R'] = $reference;
        }

        return $query;
    }

    /**
     * Silenced, as Symfony and web-token do: error handlers still log it, but it is not displayed.
     */
    private static function deprecateColorArgument(string $method): void
    {
        @trigger_error(
            sprintf(
                'Since 2.3, passing $color to %s() is deprecated: it has no effect and is removed in 3.0.',
                $method,
            ),
            E_USER_DEPRECATED,
        );
    }
}
