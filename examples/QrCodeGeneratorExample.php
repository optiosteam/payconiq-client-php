<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Optios\Payconiq\Enum\QrImageFormat;
use Optios\Payconiq\Enum\QrImageSize;
use Optios\Payconiq\PayconiqQrCodeGenerator;

// A payment's QR link (Payment::getQrLink()) in another format or size. The defaults are PNG and SMALL.
$qrLink = 'https://qrcodegenerator.api.bancontact.net/qrcode?c=https%3A%2F%2Fpay.bancontact.net%2Fpay%2F2%2F73a222xxxxxxxxx00964';
var_dump(PayconiqQrCodeGenerator::customizePaymentQrLink($qrLink, QrImageFormat::SVG, QrImageSize::EXTRA_LARGE));

// A static QR code sticker
var_dump(PayconiqQrCodeGenerator::generateStaticQrCodeLink('abc123', 'POS00001'));

// A QR code with metadata, for example on a receipt
var_dump(PayconiqQrCodeGenerator::generateQrCodeWithMetadata('abc123', description: 'Invoice 42', amount: 1500));
