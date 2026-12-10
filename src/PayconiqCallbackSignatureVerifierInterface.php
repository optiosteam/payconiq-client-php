<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use Jose\Component\Signature\JWS;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;

interface PayconiqCallbackSignatureVerifierInterface
{
    /**
     * False when the signature is not valid, and also when Bancontact's key set could not be fetched or cached.
     * Use loadAndVerifyJWS() to tell these apart.
     *
     * @param string $token the Signature header of the callback
     * @param string $payload the raw callback body
     */
    public function isValid(string $token, string $payload): bool;

    /**
     * @param string $token the Signature header of the callback
     * @param string $payload the raw callback body
     *
     * @throws PayconiqCallbackSignatureVerificationException when the signature is not valid; the message says why
     * @throws PayconiqJWKSetException when Bancontact's key set could not be fetched, read or cached
     */
    public function loadAndVerifyJWS(string $token, string $payload): JWS;
}
