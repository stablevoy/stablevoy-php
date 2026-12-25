<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The price of every period as the shop set it, converted to US cents when each period invoice is made. */
final class SubscriptionPrice
{
    public function __construct(
        /** ISO 4217 code, or the code of a currency the store added itself. */
        public readonly string $currency,
        /** In the smallest unit: 1999 with exponent 2 is 19.99. */
        public readonly int $amount,
        public readonly int $exponent,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('currency'), $f->int('amount'), $f->int('exponent'));
    }
}
