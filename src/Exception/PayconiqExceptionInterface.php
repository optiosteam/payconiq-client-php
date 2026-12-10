<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use Throwable;

/**
 * Every exception this library throws implements this interface, so catching it catches them all.
 */
interface PayconiqExceptionInterface extends Throwable {}
