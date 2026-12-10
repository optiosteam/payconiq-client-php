# Upgrading from 2.x to 3.0

3.0 cleans up the API. Most changes are small renames. Start with the constructors, then search your code for each item below.

## Requirements

- PHP 8.3 or higher.
- Guzzle 7.9 or higher (Guzzle 8 works too).
- Symfony Cache 6.4, 7.4 or 8.0. It is always required, even if you pass your own cache.
- Carbon 3.8 or higher.
- The `mbstring` extension, or `symfony/polyfill-mbstring`, which Carbon already installs.

## The environment is an enum

`bool $useProd` is replaced by the `Environment` enum, and it moved to the second argument of both constructors.

```php
// 2.x
$client = new PayconiqApiClient($apiKey, null, false);
$verifier = new PayconiqCallbackSignatureVerifier($paymentProfileId, null, null, false);

// 3.0
use Optios\Payconiq\Enum\Environment;

$client = new PayconiqApiClient($apiKey, Environment::PREPRODUCTION);
$verifier = new PayconiqCallbackSignatureVerifier($paymentProfileId, Environment::PREPRODUCTION);
```

`Environment::PRODUCTION` is still the default.

The URL constants are removed. Use the enum instead:

| 2.x | 3.0 |
|---|---|
| `PayconiqApiClient::API_ENDPOINT_PRODUCTION . PayconiqApiClient::API_VERSION` | `Environment::PRODUCTION->apiBaseUrl()` |
| `PayconiqApiClient::API_ENDPOINT_STAGING . PayconiqApiClient::API_VERSION` | `Environment::PREPRODUCTION->apiBaseUrl()` |
| `$client->getApiEndpointBase()` | `$environment->apiBaseUrl()` |
| `PayconiqCallbackSignatureVerifier::CERTIFICATES_PRODUCTION_URL` | `Environment::PRODUCTION->keySetUrl()` |
| `PayconiqCallbackSignatureVerifier::CERTIFICATES_STAGING_URL` | `Environment::PREPRODUCTION->keySetUrl()` |

`apiBaseUrl()` includes `/v3` and has no trailing slash.

## Your own HTTP client or cache

Both constructors now take standard interfaces, as named arguments after the environment:

- `httpClient`: any [PSR-18](https://www.php-fig.org/psr/psr-18/) client instead of `GuzzleHttp\ClientInterface`. A Guzzle client is a PSR-18 client, so you can keep passing it.
- `cache`: any [PSR-6](https://www.php-fig.org/psr/psr-6/) cache instead of Symfony's `AdapterInterface`. Symfony cache adapters are PSR-6 caches, so you can keep passing them.

```php
// 2.x
$client = new PayconiqApiClient($apiKey, $guzzle);
$verifier = new PayconiqCallbackSignatureVerifier($paymentProfileId, $guzzle, $cache);

// 3.0
$client = new PayconiqApiClient($apiKey, httpClient: $guzzle);
$verifier = new PayconiqCallbackSignatureVerifier($paymentProfileId, httpClient: $guzzle, cache: $cache);
```

The default HTTP client of `PayconiqApiClient` now uses your system's CA certificates, like Guzzle does by default, instead of the copy in `composer/ca-bundle`, which is no longer a dependency.

The library now handles HTTP error statuses itself, so Guzzle's `http_errors` option no longer matters. Redirects are no longer followed: any answer other than 2xx throws a `PayconiqApiException`. Bancontact's API does not redirect.

## Requests are immutable

`RequestPayment` and `SearchPayments` have no setters any more. Pass everything to the constructor, with named arguments.

```php
// 2.x
$requestPayment = new RequestPayment(100);
$requestPayment->setCallbackUrl('https://mywebsite.com/api/payconiq-webhook');
$requestPayment->setReference('ref123456');

$search = new SearchPayments($from);
$search->setTo($to);
$search->setPaymentStatuses([PaymentStatus::SUCCEEDED]);

// 3.0
$requestPayment = new RequestPayment(
    amount: 100,
    callbackUrl: 'https://mywebsite.com/api/payconiq-webhook',
    reference: 'ref123456',
);

$search = new SearchPayments(from: $from, to: $to, paymentStatuses: [PaymentStatus::SUCCEEDED]);
```

`RequestPayment::createForStaticQR($amount, $posId)` is removed. Use `new RequestPayment(amount: $amount, posId: $posId)`.

`paymentStatuses` only takes `PaymentStatus` cases. In 2.x strings such as `'SUCCEEDED'` worked too: use `PaymentStatus::from('SUCCEEDED')` instead. Anything else now throws a `PayconiqInvalidArgumentException`, where 2.x threw a `ValueError`.

## Client methods

- `refundPayment($paymentId)` is renamed to `getRefundIban($paymentId)`. It returns the IBAN as a string. In 2.x it returned `true` and dropped the IBAN. Neither version refunds anything.
- `cancelPayment()` returns `void` instead of always `true`.
- `setApiKey()` and `getApiKey()` are removed. Create a new client for another API key.

## Callback verification

`loadAndVerifyJWS()` is replaced by `verify()`, which returns nothing and throws when the callback is not from Bancontact. So the library's interface no longer returns web-token's `JWS` object. The `$payload` argument is required, and the unused `$signature` argument is removed.

When Bancontact's public keys cannot be downloaded, read or loaded from your cache, or a new key is not in them yet, `verify()` now throws a `PayconiqJWKSetException`. In 2.x it threw a `PayconiqCallbackSignatureVerificationException`, as if the signature was not valid. `isValid()` still returns `false` in that case.

The message of `PayconiqCallbackSignatureVerificationException` now says why the signature is not valid, for example `The callback signature is not valid: "https://payconiq.com/sub" should match the Payment profile ID`. In 2.x the reason was hidden in a previous exception.

A callback without one of the five Payconiq headers (`https://payconiq.com/sub`, `iss`, `iat`, `jti` and `path`) is now rejected. 2.x only checked the headers that were there. Bancontact sends all five with every callback.

```php
// 2.x
$verifier->isValid($token, $payload, $signature);
$jws = $verifier->loadAndVerifyJWS($token, $payload, $signature);

// 3.0
$verifier->isValid($token, $payload);
$verifier->verify($token, $payload);
```

## Creating a payment from a callback

`createFromStdClass()` and `createFromResponse()` are removed.

```php
// 2.x
$payment = Payment::createFromStdClass(json_decode($payload));

// 3.0
$payment = Payment::createFromJson($payload);
```

| 2.x | 3.0 |
|---|---|
| `Payment::createFromStdClass($object)` | `Payment::createFromObject($object)` |
| `Payment::createFromResponse($response)` | `Payment::createFromJson((string) $response->getBody())` |
| `SearchResult::createFromResponse($response)` | `SearchResult::createFromJson((string) $response->getBody())` |
| `Creditor::createFromObject()`, `Creditor::createFromStdClass()`, `Debtor::createFromObject()`, `Debtor::createFromStdClass()` | Removed: use `Payment::createFromJson()` and its getters |

Responses and callbacks are now checked while they are read. A body that is not valid JSON, a missing field, a field of the wrong type, a date that cannot be read or an unknown payment status throws a `PayconiqInvalidResponseException` that names the field. 2.x threw a `JsonException`, `TypeError`, `ValueError` or Carbon exception instead.

## QR codes

`generateStaticQRCodeLink()` and `generateQRCodeWithMetadata()` are now spelled `generateStaticQrCodeLink()` and `generateQrCodeWithMetadata()`, like the other `Qr` names. The old spelling still works, because PHP ignores the case of method names, but update your calls: static analysis tools may warn about it.


The colour has had no effect since 2.3, and is now removed: the `QrImageColor` enum and the `$color` argument of all `PayconiqQrCodeGenerator` methods. Remove the argument from your calls.

The 35-character limit of the description and the reference now counts characters instead of bytes, so a text with accents is no longer rejected too early.

## Exceptions

Every exception now implements `PayconiqExceptionInterface`. Catch that instead of `PayconiqBaseException`, which is removed.

```php
// 2.x
} catch (PayconiqBaseException $exception) {

// 3.0
} catch (PayconiqExceptionInterface $exception) {
```

Other changes:

- **All errors are the library's own exceptions now.** In 2.x, server errors (5xx) and network errors came through as Guzzle exceptions. Now they are:
  - `PayconiqApiException` for every status other than 2xx;
  - `PayconiqTransportException` when there is no response.
- **New exceptions:** `PayconiqInvalidResponseException` (see above), and `PayconiqInvalidArgumentException` for invalid input, such as text that is not valid UTF-8, an API key with a line break, or a QR description that is too long. It extends PHP's `InvalidArgumentException`, so existing catches keep working.
- **`PayconiqApiException`:**
  - New `getStatusCode()`, which returns the HTTP status code.
  - The message is now the library's own, for example `Bancontact answered HTTP 404 to GET /payments/abc: Payment not found (PAYMENT_NOT_FOUND)`.
  - Its constructor is private.
- **`isUseProd()` is removed** from all exceptions, and so is the `$useProd` first argument of their constructors. Create them like any PHP exception, for example `new PayconiqJWKSetException($message, previous: $previous)`.
- **Exceptions extend PHP's matching exception** instead of `Exception`: `PayconiqInvalidArgumentException` extends `InvalidArgumentException`, `PayconiqInvalidResponseException` extends `UnexpectedValueException`, and the others extend `RuntimeException`.

## Final classes and interfaces

All classes are now `final`, so you can no longer extend them. `PayconiqQrCodeGenerator` can no longer be created with `new`: call its methods statically.

To replace the client or the verifier in tests, or to decorate them, use the new interfaces:

- `PayconiqApiClientInterface`
- `PayconiqCallbackSignatureVerifierInterface`

The header checkers in `Optios\Payconiq\HeaderChecker` are now `@internal`: the verifier uses them, and they can change in any release.
