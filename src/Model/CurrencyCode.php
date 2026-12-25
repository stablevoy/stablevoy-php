<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * The currency code of a request, checked for its shape only: an ISO 4217 code or the code of a currency the store added
 * itself. Which codes a store can use is the API's to say (Currencies::forStore()).
 *
 * @internal
 */
final class CurrencyCode
{
    public static function checked(string $value): string
    {
        if (preg_match('/^[A-Z][A-Z0-9]{2,9}$/D', $value) !== 1) {
            throw new \InvalidArgumentException('currency must be 3 to 10 capital letters and digits, the first a letter, such as EUR or COINS');
        }
        return $value;
    }
}
