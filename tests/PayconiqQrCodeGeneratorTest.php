<?php

namespace Tests\Optios\Payconiq;

use Exception;
use InvalidArgumentException;
use Optios\Payconiq\Enum\QrImageColor;
use Optios\Payconiq\Enum\QrImageFormat;
use Optios\Payconiq\Enum\QrImageSize;
use Optios\Payconiq\PayconiqQrCodeGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PayconiqQrCodeGeneratorTest extends TestCase
{
    #[DataProvider('getCustomizePaymentQrLinkData')]
    public function testCustomizePaymentQrLink(array $data, string $expected)
    {
        $this->assertEquals(
            $expected,
            PayconiqQrCodeGenerator::customizePaymentQrLink(
                qrLink: $data['link'],
                format: $data['format'],
                size: $data['size'],
            ),
        );
    }

    public static function getCustomizePaymentQrLinkData(): array
    {
        //phpcs:disable
        $qrLink = 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F73a222957726d63d26400964';

        return [
            'Customize - Default' => [
                'data' => [
                    'link' => $qrLink,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::SMALL,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F73a222957726d63d26400964&f=PNG&s=S&cl=magenta',
            ],
            'Customize - SVG Medium' => [
                'data' => [
                    'link' => $qrLink,
                    'format' => QrImageFormat::SVG,
                    'size' => QrImageSize::MEDIUM,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F73a222957726d63d26400964&f=SVG&s=M&cl=magenta',
            ],
            'Customize - PNG Large' => [
                'data' => [
                    'link' => $qrLink,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F73a222957726d63d26400964&f=PNG&s=L&cl=magenta',
            ],
        ];
        //phpcs:enable
    }

    #[DataProvider('getGenerateStaticQRCodeLinkData')]
    public function testGenerateStaticQRCodeLink(array $data, string $expected)
    {
        $this->assertEquals(
            $expected,
            PayconiqQrCodeGenerator::generateStaticQRCodeLink(
                paymentProfileId: $data['payment_profile_id'],
                posId: $data['pos_id'],
                format: $data['format'],
                size: $data['size'],
            ),
        );
    }

    public static function getGenerateStaticQRCodeLinkData(): array
    {
        //phpcs:disable
        $paymentProfileId = 'abc123';
        $posId = 'POS0001';

        return [
            'Static - Default' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'pos_id' => $posId,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::SMALL,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fl%2F1%2Fabc123%2FPOS0001&f=PNG&s=S&cl=magenta',
            ],
            'Static - SVG Medium' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'pos_id' => $posId,
                    'format' => QrImageFormat::SVG,
                    'size' => QrImageSize::MEDIUM,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fl%2F1%2Fabc123%2FPOS0001&f=SVG&s=M&cl=magenta',
            ],
            'Static - PNG Large' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'pos_id' => $posId,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fl%2F1%2Fabc123%2FPOS0001&f=PNG&s=L&cl=magenta',
            ],
        ];
        //phpcs:enable
    }

    #[DataProvider('getGenerateQRCodeWithMetadataData')]
    public function testGenerateQRCodeWithMetadata(array $data, $expected)
    {
        if (($expected instanceof Exception) === true) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage($expected->getMessage());
        }

        $result = PayconiqQrCodeGenerator::generateQRCodeWithMetadata(
            paymentProfileId: $data['payment_profile_id'],
            description: $data['description'],
            amount: $data['amount'],
            reference: $data['reference'],
            format: $data['format'],
            size: $data['size'],
        );

        $this->assertEquals($expected, $result);
    }

    public static function getGenerateQRCodeWithMetadataData(): array
    {
        //phpcs:disable
        $paymentProfileId = 'abc123';

        return [
            'Metadata - Default with Amount and Reference' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => null,
                    'amount' => 1000,
                    'reference' => '#123.abc!@',
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::SMALL,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Ft%2F1%2Fabc123%3FA%3D1000%26R%3D%2523123.abc%2521%2540&f=PNG&s=S&cl=magenta',
            ],
            'Metadata - SVG Medium with Description, Amount and Reference' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => 'please pay me',
                    'amount' => 1000,
                    'reference' => '#123.abc!@--%123--',
                    'format' => QrImageFormat::SVG,
                    'size' => QrImageSize::MEDIUM,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Ft%2F1%2Fabc123%3FD%3Dplease%2520pay%2520me%26A%3D1000%26R%3D%2523123.abc%2521%2540--%2525123--&f=SVG&s=M&cl=magenta',
            ],
            'Metadata - PNG Large with Amount' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => null,
                    'amount' => 9900,
                    'reference' => null,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Ft%2F1%2Fabc123%3FA%3D9900&f=PNG&s=L&cl=magenta',
            ],
            'Metadata - Expect Exception for too long description' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
                    'amount' => 9900,
                    'reference' => null,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => new InvalidArgumentException('Description max length is 35 characters'),
            ],
            'Metadata - Expect Exception for too small amount' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => 'xxx',
                    'amount' => 0,
                    'reference' => null,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => new InvalidArgumentException('Amount must be between 1 - 999999 Euro cents'),
            ],
            'Metadata - Expect Exception for too big amount' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => 'xxx',
                    'amount' => 10000000000,
                    'reference' => null,
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => new InvalidArgumentException('Amount must be between 1 - 999999 Euro cents'),
            ],
            'Metadata - Expect Exception for too long reference' => [
                'data' => [
                    'payment_profile_id' => $paymentProfileId,
                    'description' => 'xxx',
                    'amount' => 9900,
                    'reference' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
                    'format' => QrImageFormat::PNG,
                    'size' => QrImageSize::LARGE,
                ],
                'expected' => new InvalidArgumentException('Reference max length is 35 characters'),
            ],
        ];
        //phpcs:enable
    }

    public function testColorArgumentIsDeprecatedButStillApplied(): void
    {
        $deprecations = [];
        set_error_handler(function (int $level, string $message) use (&$deprecations) {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $links = [
                PayconiqQrCodeGenerator::customizePaymentQrLink(
                    'https://qrcodegenerator.api.bancontact.net/qrcode?c=x',
                    color: QrImageColor::BLACK,
                ),
                PayconiqQrCodeGenerator::generateStaticQRCodeLink('abc123', 'POS0001', color: QrImageColor::BLACK),
                PayconiqQrCodeGenerator::generateQRCodeWithMetadata(
                    'abc123',
                    null,
                    1000,
                    null,
                    QrImageFormat::PNG,
                    QrImageSize::SMALL,
                    QrImageColor::BLACK,
                ),
                PayconiqQrCodeGenerator::generateStaticQRCodeLink('abc123', 'POS0001'),
            ];
        } finally {
            restore_error_handler();
        }

        $message = 'Since 2.3, passing $color to %s() is deprecated: it has no effect and is removed in 3.0.';
        $this->assertSame(
            [
                sprintf($message, PayconiqQrCodeGenerator::class . '::customizePaymentQrLink'),
                sprintf($message, PayconiqQrCodeGenerator::class . '::generateStaticQRCodeLink'),
                sprintf($message, PayconiqQrCodeGenerator::class . '::generateQRCodeWithMetadata'),
            ],
            $deprecations,
        );
        $this->assertStringEndsWith('&cl=black', $links[0]);
        $this->assertStringEndsWith('&cl=black', $links[1]);
        $this->assertStringEndsWith('&cl=black', $links[2]);
        $this->assertStringEndsWith('&cl=magenta', $links[3]);
    }
}
