<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq\Enum;

use Optios\Payconiq\Enum\Environment;
use PHPUnit\Framework\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testProduction(): void
    {
        self::assertSame('https://merchant.api.bancontact.net/v3', Environment::PRODUCTION->apiBaseUrl());
        self::assertSame('https://jwks.bancontact.net', Environment::PRODUCTION->keySetUrl());
    }

    public function testPreproduction(): void
    {
        self::assertSame('https://merchant.api.preprod.bancontact.net/v3', Environment::PREPRODUCTION->apiBaseUrl());
        self::assertSame('https://jwks.preprod.bancontact.net', Environment::PREPRODUCTION->keySetUrl());
    }
}
