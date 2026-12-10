<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use RuntimeException;

/**
 * Bancontact's key set (JWKS) could not be fetched, is not valid, could not be read from the cache, or a new key is
 * not in it yet.
 */
final class PayconiqJWKSetException extends RuntimeException implements PayconiqExceptionInterface {}
