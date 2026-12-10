<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq;

use Iterator;
use Optios\Payconiq\Enum\QrImageFormat;
use Optios\Payconiq\Enum\QrImageSize;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;
use Optios\Payconiq\PayconiqQrCodeGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PayconiqQrCodeGeneratorTest extends TestCase
{
    private const string QR_LINK = 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F73a222957726d63d26400964';

    public function testCustomizePaymentQrLinkDefaultsToSmallPng(): void
    {
        self::assertSame(self::QR_LINK . '&f=PNG&s=S', PayconiqQrCodeGenerator::customizePaymentQrLink(self::QR_LINK));
    }

    #[DataProvider('customizePaymentQrLinkProvider')]
    public function testCustomizePaymentQrLink(QrImageFormat $format, QrImageSize $size, string $expected): void
    {
        self::assertSame($expected, PayconiqQrCodeGenerator::customizePaymentQrLink(self::QR_LINK, $format, $size));
    }

    /**
     * @return Iterator<string, array{QrImageFormat, QrImageSize, string}>
     */
    public static function customizePaymentQrLinkProvider(): Iterator
    {
        yield 'SVG medium' => [QrImageFormat::SVG, QrImageSize::MEDIUM, self::QR_LINK . '&f=SVG&s=M'];
        yield 'PNG large' => [QrImageFormat::PNG, QrImageSize::LARGE, self::QR_LINK . '&f=PNG&s=L'];
    }

    public function testCustomizePaymentQrLinkReplacesExistingImageParameters(): void
    {
        self::assertSame(
            self::QR_LINK . '&f=SVG&s=XL',
            PayconiqQrCodeGenerator::customizePaymentQrLink(self::QR_LINK . '&f=PNG&s=S', QrImageFormat::SVG, QrImageSize::EXTRA_LARGE),
        );
    }

    #[DataProvider('generateStaticQrCodeLinkProvider')]
    public function testGenerateStaticQrCodeLink(QrImageFormat $format, QrImageSize $size, string $expected): void
    {
        self::assertSame($expected, PayconiqQrCodeGenerator::generateStaticQrCodeLink('abc123', 'POS0001', $format, $size));
    }

    /**
     * @return Iterator<string, array{QrImageFormat, QrImageSize, string}>
     */
    public static function generateStaticQrCodeLinkProvider(): Iterator
    {
        $link = 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fl%2F1%2Fabc123%2FPOS0001';

        yield 'PNG small' => [QrImageFormat::PNG, QrImageSize::SMALL, $link . '&f=PNG&s=S'];
        yield 'SVG medium' => [QrImageFormat::SVG, QrImageSize::MEDIUM, $link . '&f=SVG&s=M'];
        yield 'PNG large' => [QrImageFormat::PNG, QrImageSize::LARGE, $link . '&f=PNG&s=L'];
    }

    #[DataProvider('generateQrCodeWithMetadataProvider')]
    public function testGenerateQrCodeWithMetadata(
        ?string $description,
        ?int $amount,
        ?string $reference,
        QrImageFormat $format,
        QrImageSize $size,
        string $expected,
    ): void {
        self::assertSame(
            $expected,
            PayconiqQrCodeGenerator::generateQrCodeWithMetadata('abc123', $description, $amount, $reference, $format, $size),
        );
    }

    /**
     * @return Iterator<string, array{string|null, int|null, string|null, QrImageFormat, QrImageSize, string}>
     */
    public static function generateQrCodeWithMetadataProvider(): Iterator
    {
        $link = 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Ft%2F1%2Fabc123';

        yield 'amount and reference' => [
            null,
            1000,
            '#123.abc!@',
            QrImageFormat::PNG,
            QrImageSize::SMALL,
            $link . '%3FA%3D1000%26R%3D%2523123.abc%2521%2540&f=PNG&s=S',
        ];
        yield 'description, amount and reference' => [
            'please pay me',
            1000,
            '#123.abc!@--%123--',
            QrImageFormat::SVG,
            QrImageSize::MEDIUM,
            $link . '%3FD%3Dplease%2520pay%2520me%26A%3D1000%26R%3D%2523123.abc%2521%2540--%2525123--&f=SVG&s=M',
        ];
        yield 'amount only' => [null, 9900, null, QrImageFormat::PNG, QrImageSize::LARGE, $link . '%3FA%3D9900&f=PNG&s=L'];
        yield 'no metadata' => [null, null, null, QrImageFormat::PNG, QrImageSize::SMALL, $link . '&f=PNG&s=S'];
    }

    public function testTheSpellingOf2xStillWorks(): void
    {
        // PHP ignores the case of method names, so the 2.x spelling calls the same methods
        self::assertSame(
            PayconiqQrCodeGenerator::generateStaticQrCodeLink('abc123', 'POS0001'),
            // @phpstan-ignore staticMethod.nameCase (the 2.x spelling, on purpose)
            PayconiqQrCodeGenerator::generateStaticQRCodeLink('abc123', 'POS0001'),
        );
        self::assertSame(
            PayconiqQrCodeGenerator::generateQrCodeWithMetadata('abc123', amount: 100),
            // @phpstan-ignore staticMethod.nameCase (the 2.x spelling, on purpose)
            PayconiqQrCodeGenerator::generateQRCodeWithMetadata('abc123', amount: 100),
        );
    }

    public function testGenerateQrCodeWithMetadataCountsCharactersNotBytes(): void
    {
        $text = str_repeat('é', 35);

        $link = PayconiqQrCodeGenerator::generateQrCodeWithMetadata('abc123', description: $text, reference: $text);

        self::assertStringContainsString(rawurlencode(rawurlencode($text)), $link);
    }

    public function testGenerateQrCodeWithMetadataCountsUtf8CharactersWhateverTheInternalEncoding(): void
    {
        $encoding = mb_internal_encoding();
        mb_internal_encoding('ISO-8859-1');
        try {
            $link = PayconiqQrCodeGenerator::generateQrCodeWithMetadata('abc123', description: str_repeat('é', 35));
        } finally {
            mb_internal_encoding($encoding);
        }

        self::assertStringContainsString(rawurlencode(rawurlencode(str_repeat('é', 35))), $link);
    }

    public function testGenerateQrCodeWithMetadataRejectsAProfileIdThatCannotBeInAUrl(): void
    {
        // for example read from a secret file with a line break at the end
        $this->expectException(PayconiqInvalidArgumentException::class);
        $this->expectExceptionMessage('The link is not valid');

        PayconiqQrCodeGenerator::generateQrCodeWithMetadata("abc123\n");
    }

    public function testCustomizePaymentQrLinkRejectsAnInvalidLink(): void
    {
        $this->expectException(PayconiqInvalidArgumentException::class);
        $this->expectExceptionMessage('The link is not valid: ');

        PayconiqQrCodeGenerator::customizePaymentQrLink('http://exa mple.com:99999/x');
    }

    #[DataProvider('invalidMetadataProvider')]
    public function testGenerateQrCodeWithMetadataRejectsInvalidMetadata(
        ?string $description,
        ?int $amount,
        ?string $reference,
        string $message,
    ): void {
        $this->expectException(PayconiqInvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        PayconiqQrCodeGenerator::generateQrCodeWithMetadata('abc123', $description, $amount, $reference);
    }

    /**
     * @return Iterator<string, array{string|null, int|null, string|null, string}>
     */
    public static function invalidMetadataProvider(): Iterator
    {
        $tooLong = str_repeat('x', 36);

        yield 'too long description' => [$tooLong, 9900, null, 'Description max length is 35 characters'];
        yield 'too small amount' => ['xxx', 0, null, 'Amount must be between 1 - 999999 Euro cents'];
        yield 'too big amount' => ['xxx', 1000000, null, 'Amount must be between 1 - 999999 Euro cents'];
        yield 'too long reference' => ['xxx', 9900, $tooLong, 'Reference max length is 35 characters'];
        yield 'too long description with accents' => [str_repeat('é', 36), null, null, 'Description max length is 35 characters'];
    }
}
