<?php

declare(strict_types=1);

namespace Optios\Payconiq;

use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\RequestOptions;
use JsonException;
use Optios\Payconiq\Enum\Environment;
use Optios\Payconiq\Exception\PayconiqApiException;
use Optios\Payconiq\Exception\PayconiqInvalidArgumentException;
use Optios\Payconiq\Exception\PayconiqTransportException;
use Optios\Payconiq\Request\RequestPayment;
use Optios\Payconiq\Request\SearchPayments;
use Optios\Payconiq\Resource\JsonObject;
use Optios\Payconiq\Resource\Payment\Payment;
use Optios\Payconiq\Resource\Search\SearchResult;
use Override;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SensitiveParameter;

final readonly class PayconiqApiClient implements PayconiqApiClientInterface
{
    private const int TIMEOUT = 10;
    private const int CONNECT_TIMEOUT = 2;

    private ClientInterface $httpClient;
    private RequestFactoryInterface $requestFactory;
    private StreamFactoryInterface $streamFactory;

    /**
     * @param ClientInterface|null $httpClient any PSR-18 client, such as a Guzzle client; by default a Guzzle client
     *                                         with a 10 second timeout
     *
     * @throws PayconiqInvalidArgumentException when the API key cannot be sent in a header
     */
    public function __construct(
        #[SensitiveParameter]
        private string $apiKey,
        private Environment $environment = Environment::PRODUCTION,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        // checked here, because some HTTP libraries put the invalid header value, so the key, in their error message
        if (preg_match('/\A[\x21-\x7E]*\z/', $apiKey) !== 1) {
            throw new PayconiqInvalidArgumentException(
                'The API key contains characters that cannot be sent in a header, such as a space or a line break.',
            );
        }

        $this->httpClient = $httpClient ?? new Client([
            RequestOptions::TIMEOUT => self::TIMEOUT,
            RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
            RequestOptions::VERIFY => CaBundle::getBundledCaBundlePath(),
        ]);
        $this->requestFactory = $requestFactory ?? new HttpFactory();
        $this->streamFactory = $streamFactory ?? new HttpFactory();
    }

    #[Override]
    public function requestPayment(RequestPayment $requestPayment): Payment
    {
        $posId = $requestPayment->getPosId();
        $path = $posId !== null && $posId !== '' ? '/payments/pos' : '/payments';

        return Payment::createFromJson($this->send('POST', $path, $requestPayment->toArray()));
    }

    #[Override]
    public function getPayment(string $paymentId): Payment
    {
        return Payment::createFromJson($this->send('GET', '/payments/' . rawurlencode($paymentId)));
    }

    #[Override]
    public function cancelPayment(string $paymentId): void
    {
        $this->send('DELETE', '/payments/' . rawurlencode($paymentId));
    }

    #[Override]
    public function searchPayments(SearchPayments $search, int $page = 0, int $size = 50): SearchResult
    {
        $query = http_build_query(['page' => $page, 'size' => $size]);

        return SearchResult::createFromJson($this->send('POST', '/payments/search?' . $query, $search->toArray()));
    }

    #[Override]
    public function getRefundIban(string $paymentId): string
    {
        $path = '/payments/' . rawurlencode($paymentId) . '/debtor/refundIban';

        return JsonObject::fromJson($this->send('GET', $path))->string('iban');
    }

    /**
     * @param array<string, mixed>|null $body sent as JSON
     *
     * @return string the response body
     *
     * @throws PayconiqApiException
     * @throws PayconiqInvalidArgumentException
     * @throws PayconiqTransportException
     */
    private function send(string $method, string $path, ?array $body = null): string
    {
        $request = $this->requestFactory
            ->createRequest($method, $this->environment->apiBaseUrl() . $path)
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('Accept', 'application/json');

        if ($body !== null) {
            try {
                $json = json_encode($body, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new PayconiqInvalidArgumentException(
                    sprintf('%s %s cannot be sent as JSON: %s', $method, $path, $exception->getMessage()),
                    previous: $exception,
                );
            }

            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            throw new PayconiqTransportException(
                sprintf('%s %s got no response: %s', $method, $path, $exception->getMessage()),
                previous: $exception,
            );
        }

        $statusCode = $response->getStatusCode();
        $contents = (string) $response->getBody();
        // a PSR-18 client does not follow redirects, so anything other than 2xx is an error
        if ($statusCode < 200 || $statusCode >= 300) {
            throw PayconiqApiException::fromResponse($method, $path, $statusCode, $contents);
        }

        return $contents;
    }
}
