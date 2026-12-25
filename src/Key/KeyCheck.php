<?php

declare(strict_types=1);

namespace Stablevoy\Key;

/** How a pasted or received key or secret looks. */
enum KeyCheck: string
{
    case Ok = 'ok';
    /** A character is wrong or missing: the checksum does not match, or an older value has a character no key has. */
    case Mistyped = 'mistyped';
    case NotAKey = 'not_a_key';
}
