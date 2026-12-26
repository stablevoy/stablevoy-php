<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * A day of the calendar written YYYY-MM-DD.
 *
 * @internal
 */
final class UtcDay
{
    /** Whether the text is such a day: 2026-02-31 is none, though DateTimeImmutable reads it as 3 March. */
    public static function isValid(string $text): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $text, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
    }
}
