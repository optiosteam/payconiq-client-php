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
use Jose\Component\Signature\JWSTokenSupport;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Serializer\CompactSerializer;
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

    /**
     * The headers Bancontact signs every callback with, see PayconiqSubChecker and the other header checkers.
     */
    private const array PAYCONIQ_HEADERS = [
        'https://payconiq.com/sub',
        'https://payconiq.com/iss',
        'https://payconiq.com/iat',
        'https://payconiq.com/jti',
        'https://payconiq.com/path',
    ];

    private ClientInterface $httpClient;
    private CacheItemPoolInterface $cache;
    private RequestFactoryInterface $requestFactory;
    private HeaderCheckerManager $headerCheckerManager;
    private JWSVerifier $jwsVerifier;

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
        $this->headerCheckerManager = new HeaderCheckerManager(
            [
                new AlgorithmChecker(['ES256']),
                new PayconiqSubChecker($paymentProfileId),
                new PayconiqIssChecker(),
                new PayconiqIssuedAtChecker(),
                new PayconiqJtiChecker(),
                new PayconiqPathChecker(),
            ],
            [new JWSTokenSupport()],
        );
        $this->jwsVerifier = new JWSVerifier(new AlgorithmManager([new ES256()]));
    }

    #[Override]
    public function isValid(string $token, string $payload): bool
    {
        try {
            $this->verify($token, $payload);
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    #[Override]
    public function verify(string $token, string $payload): void
    {
        try {
            $jws = (new CompactSerializer())->unserialize($this->normalizeEcdsaSigIfNeeded($token, partLen: 32));
            // web-token only checks the headers that are there, so a token without them would pass
            $this->headerCheckerManager->check($jws, 0, self::PAYCONIQ_HEADERS);
        } catch (Throwable $exception) {
            throw $this->notValid($exception->getMessage(), $exception);
        }

        $keyId = $jws->getSignature(0)->getProtectedHeader()['kid'] ?? null;
        $keyId = is_string($keyId) === true ? $keyId : null;
        [$jwkSet, $downloaded] = $this->getJWKSet($keyId);

        try {
            // every key in Bancontact's key set is trusted: the key ID only decides when it is fetched again
            $verified = $this->jwsVerifier->verify($jws, $jwkSet, 0, $payload)->isVerified();
        } catch (Throwable $exception) {
            throw $this->notValid($exception->getMessage(), $exception);
        }

        if ($verified === true) {
            return;
        }

        if ($keyId === null || $jwkSet->has($keyId) === true) {
            throw $this->notValid('it does not match the body');
        }

        if ($downloaded === false) {
            // Bancontact may have added the key since, and sends the callback again after an error
            throw new PayconiqJWKSetException('The key ID is not in the key set, which was fetched less than 5 minutes ago.');
        }

        throw $this->notValid('its key ID is not in Bancontact\'s key set');
    }

    private function notValid(string $reason, ?Throwable $previous = null): PayconiqCallbackSignatureVerificationException
    {
        return new PayconiqCallbackSignatureVerificationException(
            sprintf('The callback signature is not valid: %s', $reason),
            previous: $previous,
        );
    }

    /**
     * Bancontact may rotate its keys without notice, so a token with a key ID that is not in the cached key set
     * fetches the key set again. After a fetch that worked, the next one waits 5 minutes, so tokens with unknown key
     * IDs cannot flood the key server.
     *
     * @return array{JWKSet, bool} the key set, and whether it was fetched during this call
     *
     * @throws PayconiqJWKSetException
     */
    private function getJWKSet(?string $keyId): array
    {
        try {
            $jwkSet = $this->cachedJWKSet();
            if ($jwkSet === null) {
                return [$this->fetchJWKSet(), true];
            }

            if ($keyId === null || $jwkSet->has($keyId) === true) {
                return [$jwkSet, false];
            }

            $refetchedKey = $this->keySetCacheKey() . '_refetched';
            if ($this->cache->getItem($refetchedKey)->isHit() === true) {
                return [$jwkSet, false];
            }

            $jwkSet = $this->fetchJWKSet();
            // the 5 minutes start after a fetch that worked, so a failed fetch is tried again with the next callback
            $this->saveInCache($refetchedKey, true, self::KEY_SET_REFETCH_INTERVAL_SECONDS);

            return [$jwkSet, true];
        } catch (PayconiqJWKSetException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // for example a cache that is down: not an invalid signature, so the callback can be answered with an
            // error that makes Bancontact send it again
            throw new PayconiqJWKSetException(
                sprintf('The key set could not be loaded: %s', $exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * @throws PayconiqJWKSetException
     */
    private function cachedJWKSet(): ?JWKSet
    {
        $item = $this->cache->getItem($this->keySetCacheKey());
        $json = $item->isHit() === true ? $item->get() : null;

        return is_string($json) === true ? $this->parseJWKSet($json) : null;
    }

    /**
     * @throws PayconiqJWKSetException
     */
    private function fetchJWKSet(): JWKSet
    {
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
        $this->saveInCache($this->keySetCacheKey(), $json, self::KEY_SET_CACHE_SECONDS);

        return $jwkSet;
    }

    /**
     * A cache that cannot be written is ignored, like a save() that returns false: the key set is then fetched again
     * next time.
     */
    private function saveInCache(string $key, mixed $value, int $seconds): void
    {
        try {
            $this->cache->save($this->cache->getItem($key)->set($value)->expiresAfter($seconds));
        } catch (Throwable) {
            // nothing to do
        }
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
}
