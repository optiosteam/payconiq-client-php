<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;

interface PayconiqCallbackSignatureVerifierInterface
{
    /**
     * False when the signature is not valid, and also when Bancontact's key set could not be fetched or read from the
     * cache.
     * Use verify() to tell these apart.
     *
     * @param string $token the Signature header of the callback
     * @param string $payload the raw callback body
     */
    public function isValid(string $token, string $payload): bool;

    /**
     * Returns when the callback is from Bancontact, and throws otherwise.
     *
     * @param string $token the Signature header of the callback
     * @param string $payload the raw callback body
     *
     * @throws PayconiqCallbackSignatureVerificationException when the signature is not valid; the message says why
     * @throws PayconiqJWKSetException when Bancontact's key set could not be fetched or read from the cache, or does
     *                                 not have the token's key yet; Bancontact sends the callback again after an error
     */
    public function verify(string $token, string $payload): void;
}
