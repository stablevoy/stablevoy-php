<?php

declare(strict_types=1);

namespace Stablevoy\Resource;

/**
 * Ids are UUIDs; anything else (such as "..") could make the request reach another path with your key.
 *
 * @internal
 */
final class UuidCheck
{
    /** @param string $what starts the message of the exception */
    public static function check(string $value, string $what): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value) !== 1) {
            throw new \InvalidArgumentException("$what, like 7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d");
        }
    }
}
