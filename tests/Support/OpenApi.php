<?php

declare(strict_types=1);

namespace Stablevoy\Tests\Support;

/** The response examples of the API's own OpenAPI document (tests/Fixtures/openapi.json, refreshed by bin/refresh-openapi). */
final class OpenApi
{
    /** @var array<mixed>|null */
    private static ?array $document = null;

    /**
     * @return array<mixed>
     */
    public static function example(string $method, string $path, int $status): array
    {
        return self::read($method, $path, $status, ['example']);
    }

    /**
     * The known values of a nullable text field in the objects of a response's list, from the schema of the same document.
     *
     * @return array<mixed>
     */
    public static function knownValues(string $method, string $path, int $status, string $list, string $field): array
    {
        return self::read($method, $path, $status, ['schema', 'properties', $list, 'items', 'properties', $field, 'anyOf', 0, 'enum']);
    }

    /**
     * @param list<int|string> $keys
     *
     * @return array<mixed>
     */
    private static function read(string $method, string $path, int $status, array $keys): array
    {
        $node = self::document();
        foreach (['paths', $path, strtolower($method), 'responses', (string) $status, 'content', 'application/json', ...$keys] as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                throw new \LogicException(sprintf('Nothing for %s %s %d in the OpenAPI fixture (missing %s)', $method, $path, $status, $key));
            }
            $node = $node[$key];
        }
        if (!is_array($node)) {
            throw new \LogicException(sprintf('%s %s %d in the OpenAPI fixture is not an object or a list', $method, $path, $status));
        }
        return $node;
    }

    /**
     * @return array<mixed>
     */
    public static function document(): array
    {
        if (self::$document === null) {
            $decoded = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new \LogicException('The OpenAPI fixture is not an object');
            }
            self::$document = $decoded;
        }
        return self::$document;
    }
}
