<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Exception;

use InvalidArgumentException;
use Optios\Payconiq\Exception\PayconiqApiException;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqExceptionInterface;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;
use Optios\Payconiq\Exception\PayconiqTransportException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

final class PayconiqExceptionInterfaceTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function exceptions(): iterable
    {
        yield 'api' => [PayconiqApiException::class, RuntimeException::class];
        yield 'callback signature' => [PayconiqCallbackSignatureVerificationException::class, RuntimeException::class];
        yield 'invalid argument' => [PayconiqInvalidArgumentException::class, InvalidArgumentException::class];
        yield 'invalid response' => [PayconiqInvalidResponseException::class, UnexpectedValueException::class];
        yield 'JWK set' => [PayconiqJWKSetException::class, RuntimeException::class];
        yield 'transport' => [PayconiqTransportException::class, RuntimeException::class];
    }

    /**
     * @param class-string $exception
     * @param class-string $parent
     */
    #[DataProvider('exceptions')]
    public function testExceptionImplementsTheInterfaceAndExtendsItsParent(string $exception, string $parent): void
    {
        self::assertTrue(is_subclass_of($exception, PayconiqExceptionInterface::class));
        self::assertTrue(is_subclass_of($exception, $parent));
    }
}
