<?php

declare(strict_types=1);

namespace Stablevoy\Key;

/**
 * An API key or a webhook secret in use. Spaces and line breaks around it are dropped, since a value read from a file often
 * ends with one. A dump of an object that holds it does not show the value, and it cannot be serialized.
 *
 * @internal
 */
final class SecretText
{
    private function __construct(#[\SensitiveParameter] private readonly string $value) {}

    /** Null when nothing is left, or when a character is left that no key or secret has. */
    public static function tryFrom(#[\SensitiveParameter] string $value): ?self
    {
        $text = trim($value, " \t\r\n");
        return preg_match('/^[\x21-\x7e]+$/D', $text) === 1 ? new self($text) : null;
    }

    public function reveal(): string
    {
        return $this->value;
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => 'hidden'];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new \LogicException('An API key or a webhook secret cannot be serialized');
    }
}
