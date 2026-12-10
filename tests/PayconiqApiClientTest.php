<?php

declare(strict_types=1);

namespace Tests\Optios\Payconiq;

use ArrayObject;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Enum\PaymentStatus;
use Optios\Payconiq\Exception\PayconiqApiException;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Optios\Payconiq\Exception\PayconiqTransportException;
use Optios\Payconiq\PayconiqApiClient;
use Optios\Payconiq\Request\RequestPayment;
use Optios\Payconiq\Request\SearchPayments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

final class PayconiqApiClientTest extends TestCase
{
    private const string BASE_URL = 'https://merchant.api.preprod.bancontact.net/v3';
    private const string PAYMENT_JSON = '{"paymentId":"payment-id","createdAt":"2022-01-25T10:00:00Z","status":"PENDING","amount":10}';

    private MockHandler $mockHandler;
    /** @var ArrayObject<int, array{request: RequestInterface}> */
    private ArrayObject $history;
    private PayconiqApiClient $client;

    protected function setUp(): void
    {
        $this->mockHandler = new MockHandler();
        $this->client = new PayconiqApiClient('some-api-key', Environment::PREPRODUCTION, $this->createHttpClient());
    }

    public function testRequestPayment(): void
    {
        $this->mockHandler->append(new Response(201, [], self::PAYMENT_JSON));

        $payment = $this->client->requestPayment(new RequestPayment(amount: 10, reference: 'order-1'));

        $request = $this->sentRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(self::BASE_URL . '/payments', (string) $request->getUri());
        self::assertSame('Bearer some-api-key', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"amount":10,"currency":"EUR","reference":"order-1"}', (string) $request->getBody());
        self::assertSame('payment-id', $payment->getPaymentId());
        self::assertSame(PaymentStatus::PENDING, $payment->getStatus());
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function posIdProvider(): iterable
    {
        yield 'no POS ID' => [null, '/payments'];
        yield 'empty POS ID' => ['', '/payments'];
        yield 'POS ID' => ['pos-id', '/payments/pos'];
    }

    #[DataProvider('posIdProvider')]
    public function testRequestPaymentPath(?string $posId, string $expectedPath): void
    {
        $this->mockHandler->append(new Response(201, [], self::PAYMENT_JSON));

        $this->client->requestPayment(new RequestPayment(amount: 10, posId: $posId));

        self::assertSame(self::BASE_URL . $expectedPath, (string) $this->sentRequest()->getUri());
    }

    public function testGetPayment(): void
    {
        $this->mockHandler->append(new Response(200, [], self::PAYMENT_JSON));

        $payment = $this->client->getPayment('payment-id');

        $request = $this->sentRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame(self::BASE_URL . '/payments/payment-id', (string) $request->getUri());
        self::assertSame('Bearer some-api-key', $request->getHeaderLine('Authorization'));
        self::assertFalse($request->hasHeader('Content-Type'));
        self::assertSame('', (string) $request->getBody());
        self::assertSame('payment-id', $payment->getPaymentId());
    }

    public function testPaymentIdIsEncodedInThePath(): void
    {
        $this->mockHandler->append(new Response(200, [], self::PAYMENT_JSON));

        $this->client->getPayment('../search');

        self::assertSame(self::BASE_URL . '/payments/..%2Fsearch', (string) $this->sentRequest()->getUri());
    }

    public function testCancelPayment(): void
    {
        $this->mockHandler->append(new Response(204));

        $this->client->cancelPayment('payment-id');

        $request = $this->sentRequest();
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame(self::BASE_URL . '/payments/payment-id', (string) $request->getUri());
        self::assertSame('Bearer some-api-key', $request->getHeaderLine('Authorization'));
    }

    public function testSearchPayments(): void
    {
        $this->mockHandler->append(new Response(200, [], sprintf(
            '{"size":100,"totalPages":3,"totalElements":201,"number":2,"details":[%s]}',
            self::PAYMENT_JSON,
        )));
        $search = new SearchPayments(
            from: new DateTimeImmutable('2022-01-25T00:00:00Z'),
            paymentStatuses: [PaymentStatus::SUCCEEDED],
        );

        $result = $this->client->searchPayments($search, page: 2, size: 100);

        $request = $this->sentRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame(self::BASE_URL . '/payments/search?page=2&size=100', (string) $request->getUri());
        self::assertSame('Bearer some-api-key', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(
            '{"from":"2022-01-25T00:00:00.000Z","paymentStatuses":["SUCCEEDED"]}',
            (string) $request->getBody(),
        );
        self::assertSame(201, $result->getTotalElements());
        self::assertCount(1, $result->getDetails());
    }

    public function testSearchPaymentsDefaultPage(): void
    {
        $this->mockHandler->append(new Response(200, [], '{"size":50,"totalPages":0,"totalElements":0,"number":0}'));

        $this->client->searchPayments(new SearchPayments(new DateTimeImmutable('2022-01-25')));

        self::assertSame(self::BASE_URL . '/payments/search?page=0&size=50', (string) $this->sentRequest()->getUri());
    }

    public function testGetRefundIban(): void
    {
        $this->mockHandler->append(new Response(200, [], '{"iban":"BE68539007547034"}'));

        $iban = $this->client->getRefundIban('payment-id');

        $request = $this->sentRequest();
        self::assertSame('GET', $request->getMethod());
        self::assertSame(self::BASE_URL . '/payments/payment-id/debtor/refundIban', (string) $request->getUri());
        self::assertSame('Bearer some-api-key', $request->getHeaderLine('Authorization'));
        self::assertSame('BE68539007547034', $iban);
    }

    public function testProductionIsTheDefaultEnvironment(): void
    {
        $this->mockHandler->append(new Response(200, [], self::PAYMENT_JSON));
        $client = new PayconiqApiClient('some-api-key', httpClient: $this->createHttpClient());

        $client->getPayment('payment-id');

        self::assertSame(
            'https://merchant.api.bancontact.net/v3/payments/payment-id',
            (string) $this->sentRequest()->getUri(),
        );
    }

    public function testClientError(): void
    {
        $this->mockHandler->append(new Response(404, [], json_encode([
            'code' => 'PAYMENT_NOT_FOUND',
            'message' => 'Payment not found',
            'traceId' => 'trace-id',
            'spanId' => 'span-id',
        ], JSON_THROW_ON_ERROR)));

        try {
            $this->client->cancelPayment('payment-id');
            self::fail('Expected a PayconiqApiException');
        } catch (PayconiqApiException $exception) {
            self::assertSame(
                'Bancontact answered HTTP 404 to DELETE /payments/payment-id: Payment not found (PAYMENT_NOT_FOUND)',
                $exception->getMessage(),
            );
            self::assertSame(404, $exception->getCode());
            self::assertSame('PAYMENT_NOT_FOUND', $exception->getPayconiqCode());
            self::assertSame('Payment not found', $exception->getPayconiqMessage());
            self::assertSame('trace-id', $exception->getTraceId());
            self::assertSame('span-id', $exception->getSpanId());
        }
    }

    public function testServerErrorWithoutJsonBody(): void
    {
        $this->mockHandler->append(new Response(502, [], '<html>Bad Gateway</html>'));

        try {
            $this->client->getPayment('payment-id');
            self::fail('Expected a PayconiqApiException');
        } catch (PayconiqApiException $exception) {
            self::assertSame('Bancontact answered HTTP 502 to GET /payments/payment-id', $exception->getMessage());
            self::assertSame(502, $exception->getStatusCode());
            self::assertNull($exception->getPayconiqCode());
            self::assertNull($exception->getTraceId());
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function redirectProvider(): iterable
    {
        yield 'found' => [302];
        yield 'not modified' => [304];
    }

    #[DataProvider('redirectProvider')]
    public function testRedirectIsAnError(int $statusCode): void
    {
        // a PSR-18 client does not follow redirects, so a redirect must not look like a cancelled payment
        $this->mockHandler->append(new Response($statusCode, ['Location' => 'https://elsewhere.example/']));

        $this->expectException(PayconiqApiException::class);
        $this->expectExceptionMessage(sprintf('Bancontact answered HTTP %d to DELETE /payments/payment-id', $statusCode));

        $this->client->cancelPayment('payment-id');
    }

    public function testApiKeyWithALineBreak(): void
    {
        // for example read from a secret file; the message must not contain the key
        $this->expectException(PayconiqInvalidArgumentException::class);
        $this->expectExceptionMessage('The API key contains characters that cannot be sent in a header, such as a space or a line break.');

        new PayconiqApiClient("some-api-key\n", Environment::PREPRODUCTION, $this->createHttpClient());
    }

    public function testRequestThatIsNotValidUtf8(): void
    {
        try {
            $this->client->requestPayment(new RequestPayment(amount: 10, description: "caf\xE9"));
            self::fail('Expected a PayconiqInvalidArgumentException');
        } catch (PayconiqInvalidArgumentException $exception) {
            self::assertSame(
                'POST /payments cannot be sent as JSON: Malformed UTF-8 characters, possibly incorrectly encoded',
                $exception->getMessage(),
            );
            self::assertSame([], $this->history->getArrayCopy());
        }
    }

    public function testTransportError(): void
    {
        $connectException = new ConnectException('Connection refused', new Request('GET', self::BASE_URL . '/payments/payment-id'));
        $this->mockHandler->append($connectException);

        try {
            $this->client->getPayment('payment-id');
            self::fail('Expected a PayconiqTransportException');
        } catch (PayconiqTransportException $exception) {
            self::assertSame('GET /payments/payment-id got no response: Connection refused', $exception->getMessage());
            self::assertSame($connectException, $exception->getPrevious());
        }
    }

    public function testInvalidJsonResponse(): void
    {
        $this->mockHandler->append(new Response(200, [], '<html>Maintenance</html>'));

        $this->expectException(PayconiqInvalidResponseException::class);
        $this->expectExceptionMessage('The body is not valid JSON.');

        $this->client->getPayment('payment-id');
    }

    public function testRefundIbanMissing(): void
    {
        $this->mockHandler->append(new Response(200, [], '{}'));

        $this->expectException(PayconiqInvalidResponseException::class);
        $this->expectExceptionMessage('The field "iban" is missing.');

        $this->client->getRefundIban('payment-id');
    }

    private function createHttpClient(): Client
    {
        $this->history = new ArrayObject();
        // Guzzle adds each request to this same object
        $history = $this->history;
        $handlerStack = HandlerStack::create($this->mockHandler);
        $handlerStack->push(Middleware::history($history));

        return new Client(['handler' => $handlerStack]);
    }

    private function sentRequest(): RequestInterface
    {
        $requests = array_column($this->history->getArrayCopy(), 'request');
        self::assertCount(1, $requests);

        return $requests[0];
    }
}
