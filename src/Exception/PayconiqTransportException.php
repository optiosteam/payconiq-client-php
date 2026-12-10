<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use RuntimeException;

/**
 * The request did not get a response, for example because of a timeout or a network error.
 */
final class PayconiqTransportException extends RuntimeException implements PayconiqExceptionInterface {}
