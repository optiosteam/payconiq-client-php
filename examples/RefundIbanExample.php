<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\PayconiqApiClient;

$client = new PayconiqApiClient('MY_PAYCONIQ_API_KEY', Environment::PREPRODUCTION);

// The IBAN to refund a succeeded payment to. This does not refund anything.
var_dump($client->getRefundIban('5bdb1685b93d1c000bde96f2'));
