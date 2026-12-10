<?php

declare(strict_types=1);

namespace Optios\Payconiq\Exception;

use JsonException;
use RuntimeException;

/**
 * The Bancontact API answered with a status other than 2xx. The exception code is the HTTP status code.
 */
final class PayconiqApiException extends RuntimeException implements PayconiqExceptionInterface
{
    private function __construct(
        string $message,
        int $statusCode,
        private readonly ?string $payconiqCode,
        private readonly ?string $payconiqMessage,
        private readonly ?string $traceId,
        private readonly ?string $spanId,
    ) {
        parent::__construct($message, $statusCode);
    }

    public static function fromResponse(string $method, string $path, int $statusCode, string $body): self
    {
        try {
            $error = json_decode($body, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $error = null;
        }

        $field = static fn(string $key): ?string => is_array($error) === true && is_scalar($error[$key] ?? null) === true
            ? (string) $error[$key]
            : null;

        $payconiqCode = $field('code');
        $payconiqMessage = $field('message');
        $details = match (true) {
            $payconiqMessage !== null && $payconiqCode !== null => sprintf(': %s (%s)', $payconiqMessage, $payconiqCode),
            $payconiqMessage !== null => ': ' . $payconiqMessage,
            $payconiqCode !== null => ': ' . $payconiqCode,
            default => '',
        };

        return new self(
            message: sprintf('Bancontact answered HTTP %d to %s %s%s', $statusCode, $method, $path, $details),
            statusCode: $statusCode,
            payconiqCode: $payconiqCode,
            payconiqMessage: $payconiqMessage,
            traceId: $field('traceId'),
            spanId: $field('spanId'),
        );
    }

    public function getStatusCode(): int
    {
        return $this->getCode();
    }

    public function getPayconiqCode(): ?string
    {
        return $this->payconiqCode;
    }

    public function getPayconiqMessage(): ?string
    {
        return $this->payconiqMessage;
    }

    public function getTraceId(): ?string
    {
        return $this->traceId;
    }

    public function getSpanId(): ?string
    {
        return $this->spanId;
    }
}
