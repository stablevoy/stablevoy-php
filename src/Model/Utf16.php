<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** @internal */
final class Utf16
{
    /**
     * The length the API checks: UTF-16 units, as JavaScript counts them, so a character outside the basic plane (an
     * emoji) counts twice. Null for a string that is not UTF-8.
     */
    public static function length(string $text): ?int
    {
        $characters = preg_match_all('/./su', $text);
        if ($characters === false) {
            return null;
        }
        return $characters + (int) preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $text);
    }
}
