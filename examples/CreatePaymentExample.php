<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\PayconiqApiClient;
use Optios\Payconiq\Request\RequestPayment;

$client = new PayconiqApiClient('MY_PAYCONIQ_API_KEY', Environment::PREPRODUCTION);

// A payment for a static QR code sticker
$payment = $client->requestPayment(new RequestPayment(
    amount: 100, // € 1
    callbackUrl: 'https://mywebsite.com/api/payconiq-webhook',
    reference: 'ref123456',
    posId: 'POS00001',
));
var_dump($payment);

// A payment with its own QR code: show $payment->getQrLink()
$payment = $client->requestPayment(new RequestPayment(amount: 2500)); // € 25
var_dump($payment);
