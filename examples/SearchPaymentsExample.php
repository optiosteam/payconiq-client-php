<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Carbon\CarbonImmutable;
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\PayconiqApiClient;
use Optios\Payconiq\Request\SearchPayments;

$client = new PayconiqApiClient('MY_PAYCONIQ_API_KEY', Environment::PREPRODUCTION);

$search = new SearchPayments(
    from: CarbonImmutable::now()->subDay(),
    paymentStatuses: [PaymentStatus::SUCCEEDED],
);
var_dump($client->searchPayments($search));
