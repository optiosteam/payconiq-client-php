<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use Jose\Component\Signature\JWS;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;

interface PayconiqCallbackSignatureVerifierInterface
{
    /**
     * @param string $token the Signature header of the callback
     * @param string $payload the raw callback body
     */
    public function isValid(string $token, string $payload): bool;

    /**
     * @param string $token the Signature header of the callback
     * @param string $payload the raw callback body
     *
     * @throws PayconiqCallbackSignatureVerificationException with the reason as the previous exception
     */
    public function loadAndVerifyJWS(string $token, string $payload): JWS;
}
