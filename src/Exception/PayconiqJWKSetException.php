<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use RuntimeException;

/**
 * Bancontact's key set (JWKS) could not be fetched, is not valid, or the cache failed.
 */
final class PayconiqJWKSetException extends RuntimeException implements PayconiqExceptionInterface {}
