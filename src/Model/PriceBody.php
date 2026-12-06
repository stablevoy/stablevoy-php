<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * The price part of a request body, as invoices and subscriptions take it: US cents, or an amount in the smallest unit of
 * another currency with its code, never both. Checked before anything is sent.
 *
 * @internal
 */
final class PriceBody
{
    /**
     * @return array{amountUsdCents: int}|array{amount: int, currency: string}
     */
    public static function of(?int $amountUsdCents, ?int $amount, ?string $currency): array
    {
        if ($amountUsdCents !== null) {
            if ($amount !== null || $currency !== null) {
                throw new \InvalidArgumentException('Give amountUsdCents, or amount with currency, not both');
            }
            if ($amountUsdCents < 1) {
                throw new \InvalidArgumentException('amountUsdCents must be a positive number of US cents, for example 1999 for $19.99');
            }
            return ['amountUsdCents' => $amountUsdCents];
        }
        if ($amount === null || $currency === null) {
            throw new \InvalidArgumentException('Give amountUsdCents, or amount with currency');
        }
        if ($amount < 1) {
            throw new \InvalidArgumentException('amount must be a positive number of the smallest unit of the currency, for example 4999 for 49.99 EUR');
        }
        // The list of currencies is the API's (Currencies::list()); here only the shape of an ISO 4217 code.
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new \InvalidArgumentException('currency must be an ISO 4217 code in capitals, such as EUR');
        }
        return ['amount' => $amount, 'currency' => $currency];
    }
}
