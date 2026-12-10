<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use RuntimeException;

/**
 * A callback signature is not valid. The previous exception holds the reason.
 */
final class PayconiqCallbackSignatureVerificationException extends RuntimeException implements PayconiqExceptionInterface {}
