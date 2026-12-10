<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;
use Optios\Payconiq\PayconiqCallbackSignatureVerifier;
use Optios\Payconiq\Resource\Payment\Payment;

$verifier = new PayconiqCallbackSignatureVerifier('MY_PAYMENT_PROFILE_ID', Environment::PREPRODUCTION);

// From the callback request: the Signature header and the raw body.
// In Symfony: $request->headers->get('Signature') and $request->getContent()
$signature = 'eyJ0eXAxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxbg8xg';
$payload = '{"paymentId":"5bdb1685b93d1c000bde96f2","amount":100,"createdAt":"2020-12-01T10:22:40.487Z","expireAt":"2020-12-01T10:42:40.487Z","status":"EXPIRED","currency":"EUR"}';

try {
    $verifier->loadAndVerifyJWS($signature, $payload);
} catch (PayconiqCallbackSignatureVerificationException $exception) {
    // not from Bancontact, the reason is in $exception->getPrevious()
    exit('Invalid signature: ' . $exception->getMessage());
} catch (PayconiqJWKSetException $exception) {
    // Bancontact's public keys could not be downloaded: answer with an error, Bancontact retries for 24 hours
    exit('Could not verify the signature: ' . $exception->getMessage());
}

$payment = Payment::createFromJson($payload);
var_dump($payment->getStatus());
