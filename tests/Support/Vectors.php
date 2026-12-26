<?php

declare(strict_types=1);

namespace Stablevoy\Tests\Support;

/** tests/Fixtures/webhook-vectors.json: signed by the API's own signer, and shared by the Node, PHP and Python SDKs. */
final class Vectors
{
    /**
     * @return array<mixed>
     */
    public static function section(string $name): array
    {
        $all = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/webhook-vectors.json'), true, 512, JSON_THROW_ON_ERROR);
        $section = is_array($all) ? $all[$name] ?? null : null;
        return is_array($section) ? $section : throw new \LogicException('No section ' . $name . ' in the vectors');
    }

    /**
     * @return list<string>
     */
    public static function texts(string $section, string $list): array
    {
        $texts = self::section($section)[$list] ?? null;
        return is_array($texts) ? array_values(array_filter($texts, is_string(...))) : throw new \LogicException('No list ' . $list . ' in ' . $section);
    }
}
