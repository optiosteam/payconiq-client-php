<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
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
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;
use Optios\Payconiq\HeaderChecker\PayconiqIssChecker;
use Optios\Payconiq\HeaderChecker\PayconiqIssuedAtChecker;
use Optios\Payconiq\HeaderChecker\PayconiqJtiChecker;
use Optios\Payconiq\HeaderChecker\PayconiqPathChecker;
use Optios\Payconiq\HeaderChecker\PayconiqSubChecker;
use Override;
use phpseclib3\Crypt\EC\Formats\Signature\ASN1 as EcdsaAsn1;
use phpseclib3\Crypt\EC\Formats\Signature\IEEE as EcdsaP1363;
use phpseclib3\Math\BigInteger;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Throwable;

final readonly class PayconiqCallbackSignatureVerifier implements PayconiqCallbackSignatureVerifierInterface
{
    private const int TIMEOUT = 10;
    private const int CONNECT_TIMEOUT = 2;
    private const int KEY_SET_CACHE_SECONDS = 12 * 3600;
    private const int KEY_SET_REFETCH_INTERVAL_SECONDS = 5 * 60;

    private ClientInterface $httpClient;
    private CacheItemPoolInterface $cache;
    private RequestFactoryInterface $requestFactory;
    private JWSLoader $jwsLoader;

    /**
     * @param ClientInterface|null $httpClient any PSR-18 client, such as a Guzzle client; by default a Guzzle client
     *                                         with a 10 second timeout
     * @param CacheItemPoolInterface|null $cache any PSR-6 cache, such as a Symfony cache adapter, for Bancontact's
     *                                           key set; by default a FilesystemAdapter
     */
    public function __construct(
        string $paymentProfileId,
        private Environment $environment = Environment::PRODUCTION,
        ?ClientInterface $httpClient = null,
        ?CacheItemPoolInterface $cache = null,
        ?RequestFactoryInterface $requestFactory = null,
    ) {
        $this->httpClient = $httpClient ?? new Client([
            RequestOptions::TIMEOUT => self::TIMEOUT,
            RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
        ]);
        $this->cache = $cache ?? new FilesystemAdapter();
        $this->requestFactory = $requestFactory ?? new HttpFactory();
        $this->jwsLoader = $this->createJwsLoader($paymentProfileId);
    }

    #[Override]
    public function isValid(string $token, string $payload): bool
    {
        try {
            $this->loadAndVerify($token, $payload);
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    #[Override]
    public function loadAndVerifyJWS(string $token, string $payload): JWS
    {
        try {
            return $this->loadAndVerify($token, $payload);
        } catch (PayconiqJWKSetException $exception) {
            // a problem on Bancontact's side, not an invalid signature
            throw $exception;
        } catch (Throwable $exception) {
            throw new PayconiqCallbackSignatureVerificationException(
                sprintf('The callback signature is not valid: %s', $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    private function loadAndVerify(string $token, string $payload): JWS
    {
        $token = $this->normalizeEcdsaSigIfNeeded($token, partLen: 32);

        return $this->jwsLoader->loadAndVerify($token, $this->getJWKSet($this->keyId($token)), $payload)->getJws();
    }

    /**
     * Bancontact may rotate its keys without notice, so a token with a key ID that is not in the cached key set
     * fetches the key set again.
     *
     * @throws PayconiqJWKSetException
     */
    private function getJWKSet(?string $keyId): JWKSet
    {
        $jwkSet = $this->fetchJWKSet(refresh: false);
        if ($keyId === null || $jwkSet->has($keyId) === true || $this->claimJWKSetRefetch() === false) {
            return $jwkSet;
        }

        return $this->fetchJWKSet(refresh: true);
    }

    /**
     * Whether the key set may be fetched again, which is at most once every 5 minutes, so tokens with unknown
     * key IDs cannot flood the key server. A true result starts the 5 minutes.
     */
    private function claimJWKSetRefetch(): bool
    {
        $item = $this->cache->getItem($this->keySetCacheKey() . '_refetched');
        if ($item->isHit() === true) {
            return false;
        }

        $this->cache->save($item->set(true)->expiresAfter(self::KEY_SET_REFETCH_INTERVAL_SECONDS));

        return true;
    }

    /**
     * @param bool $refresh fetch the key set even when it is cached
     *
     * @throws PayconiqJWKSetException
     */
    private function fetchJWKSet(bool $refresh): JWKSet
    {
        $item = $this->cache->getItem($this->keySetCacheKey());
        $cached = $item->isHit() === true ? $item->get() : null;
        if ($refresh === false && is_string($cached) === true) {
            return $this->parseJWKSet($cached);
        }

        $url = $this->environment->keySetUrl();
        try {
            $response = $this->httpClient->sendRequest($this->requestFactory->createRequest('GET', $url));
        } catch (ClientExceptionInterface $exception) {
            throw new PayconiqJWKSetException(
                sprintf('Fetching the key set from %s got no response: %s', $url, $exception->getMessage()),
                previous: $exception,
            );
        }

        if ($response->getStatusCode() !== 200) {
            throw new PayconiqJWKSetException(
                sprintf('Fetching the key set from %s answered HTTP %d.', $url, $response->getStatusCode()),
            );
        }

        $json = (string) $response->getBody();
        // parsed before caching, so an invalid response is not cached
        $jwkSet = $this->parseJWKSet($json);
        $this->cache->save($item->set($json)->expiresAfter(self::KEY_SET_CACHE_SECONDS));

        return $jwkSet;
    }

    /**
     * @throws PayconiqJWKSetException
     */
    private function parseJWKSet(string $json): JWKSet
    {
        try {
            return JWKSet::createFromJson($json);
        } catch (Throwable $exception) {
            throw new PayconiqJWKSetException(
                sprintf('The key set is not valid: %s', $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * The same key as in 2.x, so an upgrade keeps using the cached key set.
     */
    private function keySetCacheKey(): string
    {
        return 'payconiq_certificates_' . md5($this->environment->keySetUrl());
    }

    /**
     * If the compact JWS uses a DER-encoded ECDSA signature, convert it to JOSE raw (r||s).
     * $partLen: 32 for ES256, 48 for ES384, 66 for ES512.
     */
    private function normalizeEcdsaSigIfNeeded(string $compactJws, int $partLen): string
    {
        [$header, $payload, $signature] = explode('.', $compactJws, limit: 3) + [null, null, null];
        if ($signature === null || $signature === '') {
            return $compactJws;
        }

        $padding = str_repeat('=', (4 - strlen($signature) % 4) % 4);
        $sig = base64_decode(strtr($signature, '-_', '+/') . $padding, strict: true);
        if ($sig === false) {
            return $compactJws;
        }

        // already raw r||s of the expected length: nothing to do
        if (strlen($sig) === 2 * $partLen) {
            return $compactJws;
        }

        // ['r' => BigInteger, 's' => BigInteger], or false or null if it is not DER
        $rs = EcdsaAsn1::load($sig);
        if (
            is_array($rs) === false
            || (($rs['r'] ?? null) instanceof BigInteger) === false
            || (($rs['s'] ?? null) instanceof BigInteger) === false
        ) {
            // not DER: leave it as it is and let the verifier decide
            return $compactJws;
        }

        // the arguments are r, s, the curve name (not needed) and the length in bits; phpseclib pads r and s, so
        // a short one still gives 2 * $partLen bytes
        $raw = EcdsaP1363::save($rs['r'], $rs['s'], '', $partLen * 8);

        return sprintf('%s.%s.%s', $header, $payload, rtrim(strtr(base64_encode($raw), '+/', '-_'), '='));
    }

    /**
     * The key ID from the token's header, or null if there is none or the token cannot be read.
     */
    private function keyId(string $token): ?string
    {
        try {
            $header = (new CompactSerializer())->unserialize($token)->getSignature(0)->getProtectedHeader();
        } catch (Throwable) {
            return null;
        }

        return is_string($header['kid'] ?? null) === true ? $header['kid'] : null;
    }

    private function createJwsLoader(string $paymentProfileId): JWSLoader
    {
        return new JWSLoader(
            new JWSSerializerManager([new CompactSerializer()]),
            new JWSVerifier(new AlgorithmManager([new ES256()])),
            new HeaderCheckerManager(
                [
                    new AlgorithmChecker(['ES256']),
                    new PayconiqSubChecker($paymentProfileId),
                    new PayconiqIssChecker(),
                    new PayconiqIssuedAtChecker(),
                    new PayconiqJtiChecker(),
                    new PayconiqPathChecker(),
                ],
                [new JWSTokenSupport()],
            ),
        );
    }
}
