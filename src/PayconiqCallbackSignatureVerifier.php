<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use Carbon\CarbonInterval;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;
use Jose\Component\Checker\AlgorithmChecker;
use Jose\Component\Checker\HeaderCheckerManager;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWKSet;
use Jose\Component\Signature\Algorithm\ES256;
use Jose\Component\Signature\JWS;
use Jose\Component\Signature\JWSLoader;
use Jose\Component\Signature\JWSTokenSupport;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Serializer\CompactSerializer;
use Jose\Component\Signature\Serializer\JWSSerializerManager;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;
use Optios\Payconiq\HeaderChecker\PayconiqIssChecker;
use Optios\Payconiq\HeaderChecker\PayconiqIssuedAtChecker;
use Optios\Payconiq\HeaderChecker\PayconiqJtiChecker;
use Optios\Payconiq\HeaderChecker\PayconiqPathChecker;
use Optios\Payconiq\HeaderChecker\PayconiqSubChecker;
use phpseclib3\Crypt\EC\Formats\Signature\ASN1 as EcdsaAsn1;
use phpseclib3\Crypt\EC\Formats\Signature\IEEE as EcdsaP1363;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class PayconiqCallbackSignatureVerifier
{
    public const  CERTIFICATES_PRODUCTION_URL = 'https://jwks.bancontact.net';
    public const  CERTIFICATES_STAGING_URL = 'https://jwks.preprod.bancontact.net';

    private const TIMEOUT = 10;
    private const CONNECT_TIMEOUT = 2;

    private ClientInterface $httpClient;
    private AdapterInterface $cache;
    private bool $useProd;
    private JWSLoader $jwsLoader;

    public function __construct(
        string $paymentProfileId,
        ?ClientInterface $httpClient = null,
        ?AdapterInterface $cache = null,
        bool $useProd = true,
    ) {
        if (null === $httpClient) {
            $httpClient = new Client([
                RequestOptions::TIMEOUT => self::TIMEOUT,
                RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
            ]);
        }

        if (null === $cache) {
            $cache = new FilesystemAdapter();
        }

        $this->httpClient = $httpClient;
        $this->cache = $cache;
        $this->useProd = $useProd;

        $this->jwsLoader = $this->initializeJwsLoader($paymentProfileId);
    }

    private function getCertificatesUrl(): string
    {
        return true === $this->useProd ? self::CERTIFICATES_PRODUCTION_URL : self::CERTIFICATES_STAGING_URL;
    }

    /**
     * @param int|null $signature Deprecated since 2.3 and will be removed in 3.0
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function isValid(string $token, ?string $payload = null, ?int $signature = 0): bool
    {
        if (func_num_args() > 2) {
            self::deprecateSignatureArgument(__METHOD__);
        }

        try {
            $token = self::normalizeEcdsaSigIfNeeded($token, 32);
            $this->jwsLoader->loadAndVerify($token, $this->getJWKSet(), $payload);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * @param int|null $signature Deprecated since 2.3 and will be removed in 3.0
     *
     * @throws PayconiqCallbackSignatureVerificationException
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function loadAndVerifyJWS(string $token, ?string $payload = null, ?int $signature = 0): JWS
    {
        if (func_num_args() > 2) {
            self::deprecateSignatureArgument(__METHOD__);
        }

        try {
            $token = self::normalizeEcdsaSigIfNeeded($token, 32);
            return $this->jwsLoader->loadAndVerify($token, $this->getJWKSet(), $payload)->getJws();
        } catch (\Throwable $e) {
            throw new PayconiqCallbackSignatureVerificationException(
                $this->useProd,
                sprintf('Something went wrong while loading and verifying the JWS. Error: %s', $e->getMessage()),
                $e->getCode(),
                $e,
            );
        }
    }

    /**
     * Silenced, as Symfony and web-token do: error handlers still log it, but it is not displayed.
     */
    private static function deprecateSignatureArgument(string $method): void
    {
        @trigger_error(
            sprintf(
                'Since 2.3, passing $signature to %s() is deprecated: it has no effect and is removed in 3.0.',
                $method,
            ),
            E_USER_DEPRECATED,
        );
    }

    /**
     * @throws PayconiqJWKSetException
     */
    private function getJWKSet(): JWKSet
    {
        try {
            $url = $this->getCertificatesUrl();
            $cacheKey = 'payconiq_certificates_' . md5($url);

            $JWKSetJson = $this->cache->get(
                key: $cacheKey,
                callback: function (ItemInterface $item) use ($url) {
                    $item->expiresAfter(CarbonInterval::hour(12));

                    $response = $this->httpClient->get($url);

                    return $response->getBody()->getContents();
                },
            );

            return JWKSet::createFromJson($JWKSetJson);
        } catch (\Throwable $e) {
            throw new PayconiqJWKSetException(
                $this->useProd,
                sprintf('Something went wrong while fetching the JWK Set. Error: %s', $e->getMessage()),
                $e->getCode(),
                $e,
            );
        }
    }

    /**
     * If the compact JWS uses a DER-encoded ECDSA signature, convert it to JOSE raw (r||s).
     * $partLen: 32 for ES256, 48 for ES384, 66 for ES512.
     */
    private static function normalizeEcdsaSigIfNeeded(string $compactJws, int $partLen = 32): string
    {
        [$h, $p, $sB64u] = explode('.', $compactJws, 3) + [null, null, null];
        if ($sB64u === null || $sB64u === '') {
            return $compactJws;
        }

        // base64url decode signature
        $pad = (4 - strlen($sB64u) % 4) % 4;
        $sig = base64_decode(strtr($sB64u, '-_', '+/') . str_repeat('=', $pad), true);
        if ($sig === false) {
            return $compactJws;
        }

        // already raw r||s of expected length? nothing to do.
        if (strlen($sig) === 2 * $partLen) {
            return $compactJws;
        }

        // Try DER → raw using phpseclib helpers
        try {
            $rs = EcdsaAsn1::load($sig); // ['r'=>BigInteger,'s'=>BigInteger]
            // phpseclib takes the length in bits; it pads r and s so a short one still gives 2 * $partLen bytes
            $raw = EcdsaP1363::save($rs['r'], $rs['s'], null, $partLen * 8);
            $sB64u = rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
            return "$h.$p.$sB64u";
        } catch (\Throwable) {
            // Not DER / not parseable - leave as-is and let the verifier decide
            return $compactJws;
        }
    }

    private function initializeJwsLoader(string $paymentProfileId): JWSLoader
    {
        return new JWSLoader(
            new JWSSerializerManager([
                new CompactSerializer(),
            ]),
            new JWSVerifier(
                new AlgorithmManager([
                    new ES256(),
                ]),
            ),
            new HeaderCheckerManager(
                [
                    new AlgorithmChecker(['ES256']),
                    new PayconiqSubChecker($paymentProfileId),
                    new PayconiqIssChecker(),
                    new PayconiqIssuedAtChecker(),
                    new PayconiqJtiChecker(),
                    new PayconiqPathChecker(),
                ],
                [
                    new JWSTokenSupport(),
                ],
            ),
        );
    }
}
