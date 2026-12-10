[![CI](https://github.com/optiosteam/payconiq-client-php/actions/workflows/tests.yaml/badge.svg?branch=main)](https://github.com/optiosteam/payconiq-client-php/actions/workflows/tests.yaml)
[![codecov](https://codecov.io/gh/optiosteam/payconiq-client-php/branch/main/graph/badge.svg?token=S62YDUXV7A)](https://codecov.io/gh/optiosteam/payconiq-client-php)

# PHP Payconiq/Wero/Bancontact API Client (unofficial)

A PHP client for the Bancontact (formerly Payconiq) merchant payment API v3: create, get, cancel and search payments, verify callbacks and build QR code links.

Development sponsored by [Optios](https://www.optios.net).

API documentation: https://docs.bancontactpro.com/apis/merchant-payment.openapi

## Supported API functions

- Instore - Terminal & Display
- Instore - Static QR Sticker
- Instore - Receipt
- Invoice
- Online - Custom Online
- Online - Checkout Flow Online
- Online - App2App Linking
- Online - Top-up

Not supported yet: Loyalty Integration, the Payout Reconciliation API, acknowledging a payment (`POST /payments/{id}/acknowledge`, for payments in `PENDING_MERCHANT_ACKNOWLEDGEMENT`), the `identifyCallbackUrl` request field, and the `succeededAt` and debtor `message` response fields.

## Installation

Requires PHP 8.3 or higher.

```bash
composer require optiosteam/payconiq-client-php
```

Upgrading from 2.x? See [UPGRADE.md](UPGRADE.md).

## Usage

The library has 3 main classes:

- `PayconiqApiClient`: calls the API to create, get, cancel and search payments.
- `PayconiqCallbackSignatureVerifier`: checks that a callback really comes from Bancontact.
- `PayconiqQrCodeGenerator`: builds QR code links.

### Creating a client

```php
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\PayconiqApiClient;

$client = new PayconiqApiClient('MY_API_KEY', Environment::PREPRODUCTION);
```

The environment is `Environment::PRODUCTION` by default.

By default the client uses Guzzle with a 10 second timeout. You can pass any [PSR-18](https://www.php-fig.org/psr/psr-18/) HTTP client instead:

```php
$client = new PayconiqApiClient('MY_API_KEY', Environment::PRODUCTION, httpClient: $myPsr18Client);
```

Type-hint `PayconiqApiClientInterface` in your own code, so you can replace the client in tests.

### Request a payment

```php
use Optios\Payconiq\Request\RequestPayment;

$payment = $client->requestPayment(new RequestPayment(
    amount: 100, // in cents, so € 1
    callbackUrl: 'https://mywebsite.com/api/payconiq-webhook',
    reference: 'ref123456',
));

$payment->getPaymentId();
$payment->getQrLink(); // show this QR code to the customer
```

With a `posId`, the payment is for a static QR code sticker:

```php
$payment = $client->requestPayment(new RequestPayment(amount: 100, posId: 'POS00001'));
```

### Get a payment

```php
$payment = $client->getPayment('5bdb1685b93d1c000bde96f2');

$payment->getStatus(); // a PaymentStatus enum, for example PaymentStatus::SUCCEEDED
```

### Cancel a payment

```php
$client->cancelPayment('5bdb1685b93d1c000bde96f2');
```

### Search payments

```php
use Carbon\CarbonImmutable;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Request\SearchPayments;

$result = $client->searchPayments(new SearchPayments(
    from: CarbonImmutable::now()->subDay(),
    paymentStatuses: [PaymentStatus::SUCCEEDED],
));

foreach ($result->getDetails() as $payment) {
    echo $payment->getPaymentId(), PHP_EOL;
}
```

Results come in pages of 50. The first page is 0: get the next one with `$client->searchPayments($search, page: 1)`. `$result->getTotalPages()` tells you how many pages there are.

### Get the refund IBAN

```php
$iban = $client->getRefundIban('5bdb1685b93d1c000bde96f2');
```

This returns the IBAN to refund a succeeded payment to. It does not refund anything: you make the bank transfer yourself. For any other payment, or without the `MERCHANT_REFUND` permission on your API key, Bancontact answers with an error.

### Verify a callback

When a payment changes, Bancontact sends a POST request to your `callbackUrl`. Check its signature before you trust the body:

```php
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;
use Optios\Payconiq\PayconiqCallbackSignatureVerifier;
use Optios\Payconiq\Resource\Payment\Payment;

$verifier = new PayconiqCallbackSignatureVerifier('MY_PAYMENT_PROFILE_ID', Environment::PREPRODUCTION);

// In Symfony: $request->headers->get('Signature') and $request->getContent()
$signature = $_SERVER['HTTP_SIGNATURE'];
$payload = file_get_contents('php://input');

try {
    $verifier->verify($signature, $payload);
} catch (PayconiqCallbackSignatureVerificationException $exception) {
    // not from Bancontact, the message says why
    http_response_code(400);
    exit;
} catch (PayconiqJWKSetException $exception) {
    // Bancontact's public keys could not be loaded right now: answer with an error, Bancontact retries for 24 hours
    http_response_code(503);
    exit;
}

$payment = Payment::createFromJson($payload);
```

Use `$verifier->isValid($signature, $payload)` if you only need `true` or `false`. It also returns `false` when the public keys could not be downloaded.

The verifier downloads Bancontact's public keys and caches them for 12 hours. By default it caches them in files with Symfony's `FilesystemAdapter`. You can pass any [PSR-6](https://www.php-fig.org/psr/psr-6/) cache instead, such as a Redis adapter:

```php
$verifier = new PayconiqCallbackSignatureVerifier('MY_PAYMENT_PROFILE_ID', cache: $myPsr6Cache);
```

In production, pass your own cache. The default one is in the system's temp directory, which other apps and users on the same server can also write to.

Make sure your server clock is correct: the verifier rejects callbacks signed more than 1 minute in the future, so a clock that runs slow rejects real callbacks.

### QR code links

```php
use Optios\Payconiq\Enum\QrImageFormat;
use Optios\Payconiq\Enum\QrImageSize;
use Optios\Payconiq\PayconiqQrCodeGenerator;

// A payment's QR link ($payment->getQrLink()) in another format or size. The defaults are PNG and SMALL.
PayconiqQrCodeGenerator::customizePaymentQrLink($qrLink, QrImageFormat::SVG, QrImageSize::EXTRA_LARGE);

// A static QR code sticker
PayconiqQrCodeGenerator::generateStaticQrCodeLink('MY_PAYMENT_PROFILE_ID', 'POS00001');

// A QR code with metadata, for example on a receipt or invoice
PayconiqQrCodeGenerator::generateQrCodeWithMetadata('MY_PAYMENT_PROFILE_ID', description: 'Invoice 42', amount: 1500);
```

### Errors

Every exception this library throws implements `PayconiqExceptionInterface`, so you can catch them all at once:

| Exception | When |
|---|---|
| `PayconiqApiException` | The API answered with an error. `getStatusCode()`, `getPayconiqCode()`, `getPayconiqMessage()` and `getTraceId()` tell you more. |
| `PayconiqTransportException` | The request got no response, for example because of a timeout. |
| `PayconiqInvalidResponseException` | A response or callback body does not have the expected format. |
| `PayconiqCallbackSignatureVerificationException` | A callback signature is not valid. |
| `PayconiqJWKSetException` | Bancontact's public keys could not be downloaded or read from the cache, or a new key is not in them yet, so a callback could not be verified. |
| `PayconiqInvalidArgumentException` | You passed a value that is not valid, such as a QR description longer than 35 characters. |

```php
use Optios\Payconiq\Exception\PayconiqApiException;
use Optios\Payconiq\Exception\PayconiqExceptionInterface;

try {
    $payment = $client->getPayment($paymentId);
} catch (PayconiqApiException $exception) {
    if ($exception->getStatusCode() === 404) {
        // the payment does not exist
    }
} catch (PayconiqExceptionInterface $exception) {
    // any other problem
}
```

More examples are in the [examples](examples) folder.

## Versioning

This library follows [semantic versioning](https://semver.org). Parameter names of public methods are covered too, so you can use named arguments safely: a renamed parameter only happens in a major version, and is listed in UPGRADE.md.

## Development

```bash
composer install
composer check   # code style, static analysis and tests
```

Or run them one by one: `composer cs`, `composer stan`, `composer test`. Use `composer cs-fix` to fix the code style.

## Contributing

Pull requests for bug fixes and improvements are welcome. Please describe the change, add tests, and make sure `composer check` passes.

Use named arguments for PHP's own functions and this library's code when they make a call clearer: to skip optional arguments, for bare `true`, `false`, `null`, `''` or numbers, and for long constructors. Call other libraries with positional arguments, because their parameter names may change in a minor version.

## License

MIT, see [LICENSE](LICENSE).
