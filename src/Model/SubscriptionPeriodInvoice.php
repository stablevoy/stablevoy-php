<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** An invoice of a period: attempt 1 is the period invoice, attempt 2 the second invoice made when the first went unpaid. */
final class SubscriptionPeriodInvoice
{
    public function __construct(
        public readonly string $id,
        public readonly int $attempt,
        /** See InvoiceStatus. */
        public readonly string $status,
        public readonly int $amountUsdCents,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('id'), $f->int('attempt'), $f->string('status'), $f->int('amountUsdCents'));
    }
}
