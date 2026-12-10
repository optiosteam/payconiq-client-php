<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\PayconiqApiClient;

$client = new PayconiqApiClient('MY_PAYCONIQ_API_KEY', Environment::PREPRODUCTION);

var_dump($client->getPayment('5bdb1685b93d1c000bde96f2'));
