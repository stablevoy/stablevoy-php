<?php

declare(strict_types=1);

namespace Stablevoy\Model;

use Stablevoy\Exception\UnexpectedResponseException;

/**
 * Strict reads from a decoded JSON object. A missing field or one of the wrong type is an error naming the field,
 * never a silent default.
 *
 * @internal
 */
final class Fields
{
    /** 2^53 - 1: a larger number cannot be read exactly in every language the API has a library for, and the API sends none. */
    private const MAX_COUNT = 9_007_199_254_740_991;
    /** An ISO 8601 moment with seconds and a zone, the only form the API sends. DateTimeImmutable reads much more: '' and 'now' are the current time. */
    private const MOMENT = '/^(\d{4}-\d{2}-\d{2})T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,9})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D';

    /**
     * @param array<mixed> $data
     */
    public function __construct(
        private readonly array $data,
        private readonly string $path,
    ) {}

    /**
     * @param mixed $value a decoded JSON value expected to be an object
     */
    public static function of(mixed $value, string $path): self
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new UnexpectedResponseException(sprintf('%s is not a JSON object', $path));
        }
        return new self($value, $path);
    }

    public function string(string $key): string
    {
        $value = $this->value($key);
        if (!is_string($value)) {
            throw $this->wrong($key, 'a string');
        }
        return $value;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->value($key);
        if ($value !== null && !is_string($value)) {
            throw $this->wrong($key, 'a string or null');
        }
        return $value;
    }

    /** A whole number, 0 or more. */
    public function int(string $key): int
    {
        return self::count($this->value($key)) ?? throw $this->wrong($key, 'a whole number, 0 or more');
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->value($key);
        return $value === null ? null : self::count($value) ?? throw $this->wrong($key, 'a whole number, 0 or more, or null');
    }

    /** An amount in the smallest unit of a token, sent as text because it can be larger than a number holds. */
    public function amount(string $key): string
    {
        $value = $this->string($key);
        if (preg_match('/^[0-9]+$/D', $value) !== 1) {
            throw $this->wrong($key, 'an amount in digits');
        }
        return $value;
    }

    public function bool(string $key): bool
    {
        $value = $this->value($key);
        if (!is_bool($value)) {
            throw $this->wrong($key, 'a boolean');
        }
        return $value;
    }

    public function date(string $key): \DateTimeImmutable
    {
        return $this->parseDate($key, $this->string($key));
    }

    public function nullableDate(string $key): ?\DateTimeImmutable
    {
        $value = $this->nullableString($key);
        return $value === null ? null : $this->parseDate($key, $value);
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        return array_map(
            function (mixed $item) use ($key): string {
                if (!is_string($item)) {
                    throw $this->wrong($key, 'a list of strings');
                }
                return $item;
            },
            $this->list($key),
        );
    }

    /**
     * @return list<mixed>
     */
    public function list(string $key): array
    {
        $value = $this->value($key);
        if (!is_array($value) || !array_is_list($value)) {
            throw $this->wrong($key, 'a list');
        }
        return $value;
    }

    /**
     * Each item of a decoded JSON list of objects, parsed with $parse; the items are named $path[0], $path[1], ... in errors.
     *
     * @template T
     * @param callable(self): T $parse
     * @return list<T>
     */
    public static function listOf(mixed $value, string $path, callable $parse): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new UnexpectedResponseException(sprintf('%s is not a list', $path));
        }
        return array_map(static fn(mixed $item, int $i): mixed => $parse(self::of($item, "{$path}[$i]")), $value, array_keys($value));
    }

    /**
     * Each item of the list of objects under $key, parsed with $parse.
     *
     * @template T
     * @param callable(self): T $parse
     * @return list<T>
     */
    public function objects(string $key, callable $parse): array
    {
        return self::listOf($this->list($key), $this->path($key), $parse);
    }

    public function object(string $key): self
    {
        return self::of($this->value($key), $this->path($key));
    }

    /** An object or null; the key itself must be there. */
    public function nullableObject(string $key): ?self
    {
        return $this->value($key) === null ? null : $this->object($key);
    }

    /**
     * @return array<mixed> the object as decoded, for data this library does not model
     */
    public function raw(): array
    {
        return $this->data;
    }

    public function path(string $key): string
    {
        return $this->path . '.' . $key;
    }

    private function value(string $key): mixed
    {
        if (!array_key_exists($key, $this->data)) {
            throw new UnexpectedResponseException(sprintf('%s is missing', $this->path($key)));
        }
        return $this->data[$key];
    }

    private function parseDate(string $key, string $value): \DateTimeImmutable
    {
        if (preg_match(self::MOMENT, $value, $part) !== 1 || !UtcDay::isValid($part[1])) {
            throw $this->wrong($key, 'an ISO 8601 date with a time zone');
        }
        return new \DateTimeImmutable($value);
    }

    /** Counts and amounts only. JSON does not tell 1999 from 1999.0, so a whole number written either way is the same one. */
    private static function count(mixed $value): ?int
    {
        if (is_float($value) && floor($value) === $value && abs($value) <= self::MAX_COUNT) {
            $value = (int) $value;
        }
        return is_int($value) && $value >= 0 && $value <= self::MAX_COUNT ? $value : null;
    }

    private function wrong(string $key, string $expected): UnexpectedResponseException
    {
        return new UnexpectedResponseException(sprintf('%s is not %s', $this->path($key), $expected));
    }
}
