<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use League\Uri\Contracts\UriException;
use League\Uri\Http;
use League\Uri\Modifier;
use Optios\Payconiq\Enum\QrImageFormat;
use Optios\Payconiq\Enum\QrImageSize;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;

final class PayconiqQrCodeGenerator
{
    public const string QRCODE_GENERATOR_URL = 'https://qrcodegenerator.api.bancontact.net/qrcode';

    public const string LOCATION_URL_SCHEME_STATIC = 'https://pay.bancontact.net/l/1/';
    public const string LOCATION_URL_SCHEME_METADATA = 'https://pay.bancontact.net/t/1/';

    private function __construct() {}

    /**
     * Sets the image format and size of the QR link of a payment (Payment::getQrLink()).
     *
     * Used for:
     * - On a display (https://docs.bancontactpro.com/guides/instore/ondisplay052025v4)
     * - Online sales (https://docs.bancontactpro.com/guides/online/onlinesales)
     *
     * @throws PayconiqInvalidArgumentException when the link cannot be read as a URL
     */
    public static function customizePaymentQrLink(
        string $qrLink,
        QrImageFormat $format = QrImageFormat::PNG,
        QrImageSize $size = QrImageSize::SMALL,
    ): string {
        return self::addImageParameters($qrLink, $format, $size);
    }

    /**
     * Used for:
     * - Static QR code (https://docs.bancontactpro.com/guides/instore/staticqr052025v4)
     */
    public static function generateStaticQrCodeLink(
        string $paymentProfileId,
        string $posId,
        QrImageFormat $format = QrImageFormat::PNG,
        QrImageSize $size = QrImageSize::SMALL,
    ): string {
        return self::generatorLink(self::LOCATION_URL_SCHEME_STATIC . $paymentProfileId . '/' . $posId, $format, $size);
    }

    /**
     * Used for:
     * - On a receipt (https://docs.bancontactpro.com/guides/instore/receipt052025v4)
     * - Invoice (https://docs.bancontactpro.com/guides/invoice/invoice052025v4)
     * - Top up (https://docs.bancontactpro.com/guides/online/topup052025v4)
     *
     * @param int|null $amount in euro cents
     *
     * @throws PayconiqInvalidArgumentException for metadata that is not valid, or a payment profile ID that cannot be
     *                                          used in a URL
     */
    public static function generateQrCodeWithMetadata(
        string $paymentProfileId,
        ?string $description = null,
        ?int $amount = null,
        ?string $reference = null,
        QrImageFormat $format = QrImageFormat::PNG,
        QrImageSize $size = QrImageSize::SMALL,
    ): string {
        $payload = self::modifier(self::LOCATION_URL_SCHEME_METADATA . $paymentProfileId)
            ->mergeQueryParameters(self::metadataQuery($description, $amount, $reference))
            ->toString();

        return self::generatorLink($payload, $format, $size);
    }

    private static function generatorLink(string $payload, QrImageFormat $format, QrImageSize $size): string
    {
        $link = self::modifier(self::QRCODE_GENERATOR_URL)
            ->mergeQueryParameters(['c' => $payload])
            ->toString();

        return self::addImageParameters($link, $format, $size);
    }

    /**
     * @throws PayconiqInvalidArgumentException
     */
    private static function addImageParameters(string $qrLink, QrImageFormat $format, QrImageSize $size): string
    {
        return self::modifier($qrLink)
            ->mergeQueryParameters([
                'f' => $format->value,
                's' => $size->value,
            ])
            ->toString();
    }

    /**
     * @throws PayconiqInvalidArgumentException
     */
    private static function modifier(string $link): Modifier
    {
        try {
            return Modifier::wrap(Http::new($link));
        } catch (UriException $exception) {
            throw new PayconiqInvalidArgumentException(
                sprintf('The link is not valid: %s', $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * @return array<string, string|int> the D (description), A (amount) and R (reference) parameters that are set
     *
     * @throws PayconiqInvalidArgumentException
     */
    private static function metadataQuery(?string $description, ?int $amount, ?string $reference): array
    {
        $query = [];
        if ($description !== null && $description !== '') {
            if (mb_strlen($description, 'UTF-8') > 35) {
                throw new PayconiqInvalidArgumentException('Description max length is 35 characters');
            }

            $query['D'] = $description;
        }

        if ($amount !== null) {
            if ($amount < 1 || $amount > 999999) {
                throw new PayconiqInvalidArgumentException('Amount must be between 1 - 999999 Euro cents');
            }

            $query['A'] = $amount;
        }

        if ($reference !== null && $reference !== '') {
            if (mb_strlen($reference, 'UTF-8') > 35) {
                throw new PayconiqInvalidArgumentException('Reference max length is 35 characters');
            }

            $query['R'] = $reference;
        }

        return $query;
    }
}
