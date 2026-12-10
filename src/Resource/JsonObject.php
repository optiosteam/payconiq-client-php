<?php

declare(strict_types=1);

namespace Optios\Payconiq\Resource;

use BackedEnum;
use Carbon\CarbonImmutable;
use JsonException;
use Optios\Payconiq\Exception\PayconiqInvalidResponseException;
use Throwable;

/**
 * Reads typed fields from a decoded JSON object, so a response that does not match throws one clear exception.
 *
 * Scalars are accepted for string and int fields, as Bancontact has changed formats without notice before.
 *
 * @internal
 */
final readonly class JsonObject
{
    private function __construct(
        private object $object,
        private string $path,
    ) {}

    /**
     * @throws PayconiqInvalidResponseException
     */
    public static function fromJson(string $json): self
    {
        try {
            $decoded = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new PayconiqInvalidResponseException('The body is not valid JSON.', previous: $exception);
        }

        if (is_object($decoded) === false) {
            throw new PayconiqInvalidResponseException('The body is not a JSON object.');
        }

        return new self($decoded, path: '');
    }

    public static function fromObject(object $object): self
    {
        return new self($object, path: '');
    }

    /**
     * @throws PayconiqInvalidResponseException
     */
    public function string(string $key): string
    {
        return $this->nullableString($key) ?? throw $this->invalid($key, 'is missing');
    }

    /**
     * @throws PayconiqInvalidResponseException
     */
    public function nullableString(string $key): ?string
    {
        $value = $this->value($key);

        return match (true) {
            $value === null => null,
            is_string($value) === true, is_int($value) === true, is_float($value) === true => (string) $value,
            default => throw $this->invalid($key, 'is not a string'),
        };
    }

    /**
     * @throws PayconiqInvalidResponseException
     */
    public function int(string $key): int
    {
        $value = $this->value($key);

        return match (true) {
            is_int($value) === true => $value,
            is_string($value) === true && preg_match('/^-?\d+$/D', $value) === 1 => (int) $value,
            default => throw $this->invalid($key, $value === null ? 'is missing' : 'is not an integer'),
        };
    }

    /**
     * @template T of BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T
     *
     * @throws PayconiqInvalidResponseException
     */
    public function enum(string $key, string $enum): BackedEnum
    {
        $value = $this->string($key);

        return $enum::tryFrom($value) ?? throw $this->invalid($key, sprintf('has the unknown value "%s"', $value));
    }

    /**
     * @throws PayconiqInvalidResponseException
     */
    public function date(string $key): CarbonImmutable
    {
        return $this->nullableDate($key) ?? throw $this->invalid($key, 'is missing');
    }

    /**
     * @throws PayconiqInvalidResponseException
     */
    public function nullableDate(string $key): ?CarbonImmutable
    {
        $value = $this->nullableString($key);
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return new CarbonImmutable($value);
        } catch (Throwable) {
            throw $this->invalid($key, 'is not a date');
        }
    }

    /**
     * @throws PayconiqInvalidResponseException
     */
    public function nullableObject(string $key): ?self
    {
        $value = $this->value($key);

        return match (true) {
            $value === null => null,
            is_object($value) === true => new self($value, $this->path . $key . '.'),
            default => throw $this->invalid($key, 'is not an object'),
        };
    }

    /**
     * @return list<self> an empty list when the field is missing
     *
     * @throws PayconiqInvalidResponseException
     */
    public function objects(string $key): array
    {
        $value = $this->value($key) ?? [];
        if (is_array($value) === false) {
            throw $this->invalid($key, 'is not a list');
        }

        $objects = [];
        foreach (array_values($value) as $index => $item) {
            if (is_object($item) === false) {
                throw $this->invalid(sprintf('%s.%d', $key, $index), 'is not an object');
            }

            $objects[] = new self($item, sprintf('%s%s.%d.', $this->path, $key, $index));
        }

        return $objects;
    }

    private function value(string $key): mixed
    {
        return get_object_vars($this->object)[$key] ?? null;
    }

    private function invalid(string $key, string $problem): PayconiqInvalidResponseException
    {
        return new PayconiqInvalidResponseException(sprintf('The field "%s%s" %s.', $this->path, $key, $problem));
    }
}
