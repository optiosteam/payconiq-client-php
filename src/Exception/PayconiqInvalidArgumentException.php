<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use InvalidArgumentException;

/**
 * A value passed to this library is not valid.
 */
final class PayconiqInvalidArgumentException extends InvalidArgumentException implements PayconiqExceptionInterface {}
