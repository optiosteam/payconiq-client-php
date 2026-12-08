<?php

namespace Tests\Optios\Payconiq;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Core\JWKSet;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\ES256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use Optios\Payconiq\PayconiqCallbackSignatureVerifier;
use phpseclib3\Crypt\EC\Formats\Signature\ASN1;
use phpseclib3\Math\BigInteger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Verifies real ES256 tokens with the real JWSLoader, so a change in web-token's API or behaviour shows up here,
 * which the mocked loader in PayconiqCallbackSignatureVerifierTest cannot catch.
 */
class PayconiqCallbackSignatureVerifierSignedTokenTest extends TestCase
{
    private const PAYMENT_PROFILE_ID = 'profileId';
    private const PAYLOAD = '{"paymentId":"abc","status":"SUCCEEDED"}';

    private JWK $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->key = (new JWKFactory())->ec('P-256', ['kid' => 'k1', 'use' => 'sig', 'alg' => 'ES256']);
    }

    public function testValidToken(): void
    {
        $token = $this->signedToken();

        $this->assertTrue($this->verifier()->isValid($token, self::PAYLOAD));

        $jws = $this->verifier()->loadAndVerifyJWS($token, self::PAYLOAD);
        $this->assertSame(
            self::PAYMENT_PROFILE_ID,
            $jws->getSignature(0)->getProtectedHeaderParameter('https://payconiq.com/sub'),
        );
    }

    public function testValidTokenWithDerEncodedSignature(): void
    {
        $token = $this->withDerEncodedSignature($this->signedToken());

        $this->assertTrue($this->verifier()->isValid($token, self::PAYLOAD));
    }

    public function testDerEncodedSignatureWithShortRAndS(): void
    {
        // About 1 signature in 128 has an r or s below 2^248, which DER stores in 31 bytes or fewer.
        $token = null;
        for ($i = 0; $i < 5000 && null === $token; ++$i) {
            $candidate = $this->signedToken();
            $raw = $this->rawSignature($candidate);
            if ("\0" === $raw[0] || "\0" === $raw[32]) {
                $token = $candidate;
            }
        }
        $this->assertNotNull($token, 'No signature with a short r or s found');

        $this->assertTrue($this->verifier()->isValid($this->withDerEncodedSignature($token), self::PAYLOAD));
    }

    public function testTamperedPayload(): void
    {
        $this->assertFalse($this->verifier()->isValid($this->signedToken(), '{"paymentId":"abc","status":"FAILED"}'));
    }

    public function testTokenSignedWithAnotherKey(): void
    {
        $otherKey = (new JWKFactory())->ec('P-256', ['kid' => 'k1', 'use' => 'sig', 'alg' => 'ES256']);

        $this->assertFalse($this->verifier()->isValid($this->signedToken($otherKey), self::PAYLOAD));
    }

    public function testTokenForAnotherPaymentProfile(): void
    {
        $token = $this->signedToken(sub: 'anotherProfileId');

        $this->assertFalse($this->verifier()->isValid($token, self::PAYLOAD));
    }

    public function testWithoutSignatureArgumentNoDeprecation(): void
    {
        $token = $this->signedToken();

        $deprecations = $this->deprecationsDuring(function () use ($token) {
            $this->verifier()->isValid($token, self::PAYLOAD);
            $this->verifier()->loadAndVerifyJWS($token, self::PAYLOAD);
            $this->verifier()->isValid($token, payload: self::PAYLOAD);
        });

        $this->assertSame([], $deprecations);
    }

    public function testSignatureArgumentIsDeprecated(): void
    {
        $token = $this->signedToken();

        $deprecations = $this->deprecationsDuring(function () use ($token) {
            $this->assertTrue($this->verifier()->isValid($token, self::PAYLOAD, 0));
            $this->assertTrue($this->verifier()->isValid($token, signature: 5, payload: self::PAYLOAD));
            $this->verifier()->loadAndVerifyJWS($token, self::PAYLOAD, 0);
        });

        $message = 'Since 2.3, passing $signature to %s() is deprecated: it has no effect and is removed in 3.0.';
        $isValid = sprintf($message, PayconiqCallbackSignatureVerifier::class . '::isValid');
        $loadAndVerifyJws = sprintf($message, PayconiqCallbackSignatureVerifier::class . '::loadAndVerifyJWS');
        $this->assertSame([$isValid, $isValid, $loadAndVerifyJws], $deprecations);
    }

    /**
     * @return list<string> the E_USER_DEPRECATED messages raised while running $callback, silenced ones included
     */
    private function deprecationsDuring(callable $callback): array
    {
        $deprecations = [];
        set_error_handler(function (int $level, string $message) use (&$deprecations) {
            $deprecations[] = $message;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $callback();
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }

    private function verifier(): PayconiqCallbackSignatureVerifier
    {
        $jwks = json_encode(new JWKSet([$this->key->toPublic()]));
        $httpClient = new Client(['handler' => HandlerStack::create(new MockHandler([new Response(200, [], $jwks)]))]);

        return new PayconiqCallbackSignatureVerifier(
            paymentProfileId: self::PAYMENT_PROFILE_ID,
            httpClient: $httpClient,
            cache: new ArrayAdapter(),
            useProd: false,
        );
    }

    /**
     * A compact JWS with a detached payload and the headers Payconiq sends with a callback.
     */
    private function signedToken(?JWK $key = null, string $sub = self::PAYMENT_PROFILE_ID): string
    {
        $headers = [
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

        $jws = (new JWSBuilder(new AlgorithmManager([new ES256()])))
            ->withPayload(self::PAYLOAD, true)
            ->addSignature($key ?? $this->key, $headers)
            ->build();

        return (new CompactSerializer())->serialize($jws, 0);
    }

    private function rawSignature(string $token): string
    {
        return base64_decode(strtr(explode('.', $token)[2], '-_', '+/'));
    }

    private function withDerEncodedSignature(string $token): string
    {
        [$header, $payload] = explode('.', $token);
        $raw = $this->rawSignature($token);
        $der = ASN1::save(new BigInteger(substr($raw, 0, 32), 256), new BigInteger(substr($raw, 32), 256));

        return $header . '.' . $payload . '.' . rtrim(strtr(base64_encode($der), '+/', '-_'), '=');
    }
}
