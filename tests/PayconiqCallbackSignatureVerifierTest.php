<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq;

use ArrayObject;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Core\JWKSet;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\ES256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Exception\PayconiqCallbackSignatureVerificationException;
use Optios\Payconiq\Exception\PayconiqJWKSetException;
use Optios\Payconiq\PayconiqCallbackSignatureVerifier;
use phpseclib3\Crypt\EC\Formats\Signature\ASN1;
use phpseclib3\Math\BigInteger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Verifies real ES256 tokens with web-token's real header checks and verifier, so a change in web-token's API or behaviour shows up here.
 */
final class PayconiqCallbackSignatureVerifierTest extends TestCase
{
    private const string PAYMENT_PROFILE_ID = 'profileId';
    private const string PAYLOAD = '{"paymentId":"abc","status":"SUCCEEDED"}';
    private const string KEY_SET_URL = 'https://jwks.preprod.bancontact.net';

    private JWK $key;

    /**
     * @var ArrayObject<int, array{request: RequestInterface}> the requests the last verifier sent
     */
    private ArrayObject $history;

    protected function setUp(): void
    {
        parent::setUp();

        $this->key = (new JWKFactory())->ec('P-256', ['kid' => 'k1', 'use' => 'sig', 'alg' => 'ES256']);
    }

    public function testValidToken(): void
    {
        $token = $this->signedToken();
        $verifier = $this->verifier();

        self::assertTrue($verifier->isValid($token, self::PAYLOAD));

        $verifier->verify($token, self::PAYLOAD);

        // the key set is fetched once, then cached
        $requests = $this->sentRequests();
        self::assertCount(1, $requests);
        self::assertSame('GET', $requests[0]->getMethod());
        self::assertSame(self::KEY_SET_URL, (string) $requests[0]->getUri());
    }

    public function testKeySetCachedBy2xIsUsed(): void
    {
        // 2.x cached the key set JSON under this key, so an upgrade does not fetch it again
        $cache = new ArrayAdapter();
        $item = $cache->getItem('payconiq_certificates_' . md5(self::KEY_SET_URL));
        $cache->save($item->set((string) json_encode(new JWKSet([$this->key->toPublic()]))));

        self::assertTrue($this->verifier(new MockHandler(), $cache)->isValid($this->signedToken(), self::PAYLOAD));
        self::assertSame([], $this->sentRequests());
    }

    public function testValidTokenWithDerEncodedSignature(): void
    {
        $token = $this->withDerEncodedSignature($this->signedToken());

        self::assertTrue($this->verifier()->isValid($token, self::PAYLOAD));
    }

    public function testDerEncodedSignatureWithShortRAndS(): void
    {
        // About 1 signature in 128 has an r or s below 2^248, which DER stores in 31 bytes or fewer.
        $token = null;
        for ($i = 0; $i < 5000 && $token === null; ++$i) {
            $candidate = $this->signedToken();
            $raw = $this->rawSignature($candidate);
            if ($raw[0] === "\0" || $raw[32] === "\0") {
                $token = $candidate;
            }
        }
        self::assertNotNull($token, 'No signature with a short r or s found');

        self::assertTrue($this->verifier()->isValid($this->withDerEncodedSignature($token), self::PAYLOAD));
    }

    public function testTamperedPayload(): void
    {
        self::assertFalse($this->verifier()->isValid($this->signedToken(), '{"paymentId":"abc","status":"FAILED"}'));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function invalidTokenProvider(): iterable
    {
        yield 'tampered body' => [[], '{"paymentId":"abc","status":"FAILED"}', 'it does not match the body'];
        yield 'another payment profile' => [
            ['https://payconiq.com/sub' => 'anotherProfileId'],
            self::PAYLOAD,
            '"https://payconiq.com/sub" should match the Payment profile ID',
        ];
        yield 'issued in the future' => [
            ['https://payconiq.com/iat' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 3600)],
            self::PAYLOAD,
            'The JWT is issued in the future.',
        ];
    }

    /**
     * The message says why, so it can be logged as it is.
     *
     * @param array<string, string> $headers
     */
    #[DataProvider('invalidTokenProvider')]
    public function testInvalidTokenThrowsWithTheReason(array $headers, string $payload, string $reason): void
    {
        $this->expectException(PayconiqCallbackSignatureVerificationException::class);
        $this->expectExceptionMessage('The callback signature is not valid: ' . $reason);

        $this->verifier()->verify($this->signedToken(headers: $headers), $payload);
    }

    public function testGarbageSignature(): void
    {
        [$header, $payload] = explode('.', $this->signedToken());

        self::assertFalse($this->verifier()->isValid($header . '.' . $payload . '.Z2FyYmFnZQ', self::PAYLOAD));
    }

    public function testTokenSignedWithAnotherKey(): void
    {
        $otherKey = (new JWKFactory())->ec('P-256', ['kid' => 'k1', 'use' => 'sig', 'alg' => 'ES256']);

        self::assertFalse($this->verifier()->isValid($this->signedToken($otherKey), self::PAYLOAD));
    }

    public function testTokenForAnotherPaymentProfile(): void
    {
        $token = $this->signedToken(sub: 'anotherProfileId');

        self::assertFalse($this->verifier()->isValid($token, self::PAYLOAD));
    }

    public function testTokenWithoutAHeaderListedInCrit(): void
    {
        // Bancontact lists all Payconiq headers in crit, so web-token rejects a token without one of them
        $token = $this->signedToken(headers: ['https://payconiq.com/path' => null]);

        self::assertFalse($this->verifier()->isValid($token, self::PAYLOAD));
    }

    public function testUnknownKeyIdThrowsWithTheReason(): void
    {
        // the key set is fetched again for the unknown key ID, and still does not have it
        $verifier = $this->verifier(new MockHandler([$this->keySetResponse($this->key), $this->keySetResponse($this->key)]));
        $unknownKey = (new JWKFactory())->ec('P-256', ['kid' => 'k9', 'use' => 'sig', 'alg' => 'ES256']);

        $this->expectException(PayconiqCallbackSignatureVerificationException::class);
        $this->expectExceptionMessage('The callback signature is not valid: its key ID is not in Bancontact\'s key set');

        $verifier->verify($this->signedToken($unknownKey, headers: ['kid' => 'k9']), self::PAYLOAD);
    }

    public function testTokenThatAKeyInTheSetVerifiesIsValidWhateverItsKeyId(): void
    {
        // the key ID only decides when the key set is fetched again, not which keys are trusted
        $verifier = $this->verifier(new MockHandler([$this->keySetResponse($this->key), $this->keySetResponse($this->key)]));

        $verifier->verify($this->signedToken(headers: ['kid' => 'k9']), self::PAYLOAD);
        $this->addToAssertionCount(1);
    }

    public function testUnknownKeyIdWithinThe5MinutesIsAKeySetError(): void
    {
        $newKey = (new JWKFactory())->ec('P-256', ['kid' => 'k2', 'use' => 'sig', 'alg' => 'ES256']);
        $junkKey = (new JWKFactory())->ec('P-256', ['kid' => 'junk', 'use' => 'sig', 'alg' => 'ES256']);
        $handler = new MockHandler([
            $this->keySetResponse($this->key),
            $this->keySetResponse($this->key),
            $this->keySetResponse($this->key, $newKey),
        ]);
        $verifier = $this->verifier($handler);

        $verifier->verify($this->signedToken(), self::PAYLOAD);
        // a junk key ID fetches the key set again, which starts the 5 minutes
        self::assertFalse($verifier->isValid($this->signedToken($junkKey, headers: ['kid' => 'junk']), self::PAYLOAD));

        // Bancontact switches to a new key within those 5 minutes: an error that makes Bancontact send the callback
        // again, instead of rejecting a genuine callback
        try {
            $verifier->verify($this->signedToken($newKey, headers: ['kid' => 'k2']), self::PAYLOAD);
            self::fail('Expected a PayconiqJWKSetException');
        } catch (PayconiqJWKSetException $exception) {
            self::assertSame(
                'The key ID is not in the key set, which was fetched less than 5 minutes ago.',
                $exception->getMessage(),
            );
        }
        self::assertCount(1, $handler);
    }

    public function testTokenWithoutPayconiqHeaders(): void
    {
        $token = $this->signedToken(headers: [
            'https://payconiq.com/sub' => null,
            'https://payconiq.com/iss' => null,
            'https://payconiq.com/iat' => null,
            'https://payconiq.com/jti' => null,
            'https://payconiq.com/path' => null,
            'crit' => null,
        ]);

        $this->expectException(PayconiqCallbackSignatureVerificationException::class);
        $this->expectExceptionMessage('The following header parameters are mandatory: https://payconiq.com/sub');

        $this->verifier()->verify($token, self::PAYLOAD);
    }

    public function testTokenWithoutSubAndWithoutSubInCrit(): void
    {
        // without the sub header, the token could be for any merchant
        $token = $this->signedToken(headers: [
            'https://payconiq.com/sub' => null,
            'crit' => ['https://payconiq.com/iss', 'https://payconiq.com/iat', 'https://payconiq.com/jti', 'https://payconiq.com/path'],
        ]);

        self::assertFalse($this->verifier()->isValid($token, self::PAYLOAD));
    }

    public function testUnknownKeyIdFetchesTheKeySetAgain(): void
    {
        $oldKey = (new JWKFactory())->ec('P-256', ['kid' => 'k0', 'use' => 'sig', 'alg' => 'ES256']);
        $handler = new MockHandler([$this->keySetResponse($oldKey), $this->keySetResponse($this->key)]);
        $verifier = $this->verifier($handler);

        // the cached key set only has the old key
        self::assertTrue($verifier->isValid($this->signedToken($oldKey, headers: ['kid' => 'k0']), self::PAYLOAD));
        // Bancontact rotated its key: the new key ID is not cached yet
        self::assertTrue($verifier->isValid($this->signedToken(), self::PAYLOAD));
        self::assertCount(0, $handler);
    }

    public function testUnknownKeyIdFetchesTheKeySetAtMostOnceEvery5Minutes(): void
    {
        $oldKey = (new JWKFactory())->ec('P-256', ['kid' => 'k0', 'use' => 'sig', 'alg' => 'ES256']);
        $handler = new MockHandler([
            $this->keySetResponse($oldKey),
            $this->keySetResponse($oldKey),
            $this->keySetResponse($oldKey),
        ]);
        $verifier = $this->verifier($handler);

        // the cached key set only has the old key
        self::assertTrue($verifier->isValid($this->signedToken($oldKey, headers: ['kid' => 'k0']), self::PAYLOAD));
        // the first unknown key ID fetches the key set again, the next ones wait 5 minutes
        for ($i = 0; $i < 3; ++$i) {
            self::assertFalse($verifier->isValid($this->signedToken(), self::PAYLOAD));
        }
        self::assertCount(1, $handler);
    }

    public function testFailedRefetchIsTriedAgainWithTheNextCallback(): void
    {
        $oldKey = (new JWKFactory())->ec('P-256', ['kid' => 'k0', 'use' => 'sig', 'alg' => 'ES256']);
        $handler = new MockHandler([
            $this->keySetResponse($oldKey),
            new Response(503, [], 'Service Unavailable'),
            $this->keySetResponse($oldKey, $this->key),
        ]);
        $verifier = $this->verifier($handler);

        self::assertTrue($verifier->isValid($this->signedToken($oldKey, headers: ['kid' => 'k0']), self::PAYLOAD));
        // the new key ID fetches the key set again, but the key server is down
        try {
            $verifier->verify($this->signedToken(), self::PAYLOAD);
            self::fail('Expected a PayconiqJWKSetException');
        } catch (PayconiqJWKSetException $exception) {
            self::assertStringContainsString('answered HTTP 503', $exception->getMessage());
        }
        // the key server is up again: the 5 minutes only start after a fetch that worked
        self::assertTrue($verifier->isValid($this->signedToken(), self::PAYLOAD));
        self::assertCount(0, $handler);
    }

    public function testInvalidKeySetIsNotCached(): void
    {
        $handler = new MockHandler([
            new Response(200, [], '<html>Maintenance</html>'),
            $this->keySetResponse($this->key),
        ]);
        $verifier = $this->verifier($handler);

        self::assertFalse($verifier->isValid($this->signedToken(), self::PAYLOAD));
        self::assertTrue($verifier->isValid($this->signedToken(), self::PAYLOAD));
    }

    public function testKeySetResponseWithAnErrorStatus(): void
    {
        $verifier = $this->verifier(new MockHandler([new Response(503, [], 'Service Unavailable')]));

        $this->expectException(PayconiqJWKSetException::class);
        $this->expectExceptionMessage('Fetching the key set from ' . self::KEY_SET_URL . ' answered HTTP 503.');

        $verifier->verify($this->signedToken(), self::PAYLOAD);
    }

    public function testKeySetFetchWithoutResponse(): void
    {
        $exception = new ConnectException('Connection refused', new Request('GET', self::KEY_SET_URL));
        $verifier = $this->verifier(new MockHandler([$exception]));

        $this->expectException(PayconiqJWKSetException::class);
        $this->expectExceptionMessage('Fetching the key set from ' . self::KEY_SET_URL . ' got no response: Connection refused');

        $verifier->verify($this->signedToken(), self::PAYLOAD);
    }

    public function testInvalidKeySet(): void
    {
        $verifier = $this->verifier(new MockHandler([new Response(200, [], '<html>Maintenance</html>')]));

        $this->expectException(PayconiqJWKSetException::class);
        $this->expectExceptionMessage('The key set is not valid');

        $verifier->verify($this->signedToken(), self::PAYLOAD);
    }

    public function testCacheThatCannotBeWrittenIsIgnored(): void
    {
        $arrayAdapter = new ArrayAdapter();
        $cache = self::createStub(CacheItemPoolInterface::class);
        $cache->method('getItem')->willReturnCallback($arrayAdapter->getItem(...));
        $cache->method('save')->willThrowException(new RuntimeException('Read-only'));
        $verifier = $this->verifier(new MockHandler([$this->keySetResponse($this->key), $this->keySetResponse($this->key)]), $cache);

        // the keys were downloaded, so the callback is verified; nothing is cached, so the next one downloads them again
        $verifier->verify($this->signedToken(), self::PAYLOAD);
        $verifier->verify($this->signedToken(), self::PAYLOAD);
        self::assertCount(2, $this->sentRequests());
    }

    public function testCacheFailureIsAKeySetError(): void
    {
        // a key set error makes the README handler answer 503, so Bancontact sends the callback again
        $cache = self::createStub(CacheItemPoolInterface::class);
        $cache->method('getItem')->willThrowException(new RuntimeException('Redis is down'));

        $this->expectException(PayconiqJWKSetException::class);
        $this->expectExceptionMessage('Redis is down');

        $this->verifier(cache: $cache)->verify($this->signedToken(), self::PAYLOAD);
    }

    private function verifier(
        ?MockHandler $handler = null,
        CacheItemPoolInterface $cache = new ArrayAdapter(),
    ): PayconiqCallbackSignatureVerifier {
        $this->history = new ArrayObject();
        // Guzzle adds each request to this same object
        $history = $this->history;
        $stack = HandlerStack::create($handler ?? new MockHandler([$this->keySetResponse($this->key)]));
        $stack->push(Middleware::history($history));

        return new PayconiqCallbackSignatureVerifier(
            paymentProfileId: self::PAYMENT_PROFILE_ID,
            environment: Environment::PREPRODUCTION,
            httpClient: new Client(['handler' => $stack]),
            cache: $cache,
        );
    }

    /**
     * @return list<RequestInterface>
     */
    private function sentRequests(): array
    {
        return array_column($this->history->getArrayCopy(), 'request');
    }

    private function keySetResponse(JWK ...$keys): Response
    {
        $publicKeys = array_map(static fn(JWK $key): JWK => $key->toPublic(), $keys);

        return new Response(200, [], (string) json_encode(new JWKSet($publicKeys)));
    }

    /**
     * A compact JWS with a detached payload and the headers Payconiq sends with a callback.
     *
     * @param array<string, mixed> $headers headers to change; null removes the header
     */
    private function signedToken(
        ?JWK $key = null,
        string $sub = self::PAYMENT_PROFILE_ID,
        array $headers = [],
    ): string {
        $defaultHeaders = [
            'alg' => 'ES256',
            'kid' => 'k1',
            'typ' => 'jose+json',
            'https://payconiq.com/sub' => $sub,
            'https://payconiq.com/iss' => 'Payconiq',
            'https://payconiq.com/iat' => '2024-01-01T10:00:00.123456789Z',
            'https://payconiq.com/jti' => 'abc123',
            'https://payconiq.com/path' => 'https://example.com/callback',
            'crit' => [
                'https://payconiq.com/sub',
                'https://payconiq.com/iss',
                'https://payconiq.com/iat',
                'https://payconiq.com/jti',
                'https://payconiq.com/path',
            ],
        ];
        $headers = array_filter(array_merge($defaultHeaders, $headers), static fn($value): bool => $value !== null);

        $jws = (new JWSBuilder(new AlgorithmManager([new ES256()])))
            ->withPayload(self::PAYLOAD, true) // detached: Bancontact sends the payload as the callback body
            ->addSignature($key ?? $this->key, $headers)
            ->build();

        return (new CompactSerializer())->serialize($jws, 0); // the first signature
    }

    private function rawSignature(string $token): string
    {
        return (string) base64_decode(strtr(explode('.', $token)[2], '-_', '+/'), true);
    }

    private function withDerEncodedSignature(string $token): string
    {
        [$header, $payload] = explode('.', $token);
        $raw = $this->rawSignature($token);
        $der = ASN1::save(new BigInteger(substr($raw, 0, 32), 256), new BigInteger(substr($raw, 32), 256));

        return $header . '.' . $payload . '.' . rtrim(strtr(base64_encode($der), '+/', '-_'), '=');
    }
}
