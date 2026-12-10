<?php

declare(strict_types=1);

namespace Optios\Payconiq\Enum;

enum Environment: string
{
    case PRODUCTION = 'production';
    case PREPRODUCTION = 'preproduction';

    public function apiBaseUrl(): string
    {
        return match ($this) {
            self::PRODUCTION => 'https://merchant.api.bancontact.net/v3',
            self::PREPRODUCTION => 'https://merchant.api.preprod.bancontact.net/v3',
        };
    }

    /**
     * The key set (JWKS) that callback signatures are verified with
     */
    public function keySetUrl(): string
    {
        return match ($this) {
            self::PRODUCTION => 'https://jwks.bancontact.net',
            self::PREPRODUCTION => 'https://jwks.preprod.bancontact.net',
        };
    }
}
