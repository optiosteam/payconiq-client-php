<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use UnexpectedValueException;

/**
 * A response or callback body does not have the expected format.
 */
final class PayconiqInvalidResponseException extends UnexpectedValueException implements PayconiqExceptionInterface {}
