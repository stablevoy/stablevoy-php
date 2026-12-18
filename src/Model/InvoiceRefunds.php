<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** Every refund of an invoice, oldest first, and what can still be refunded (Refunds::list()). */
final class InvoiceRefunds
{
    /**
     * @param list<Refund> $refunds
     * @param list<RefundableAmount> $refundable
     */
    public function __construct(
        public readonly array $refunds,
        public readonly array $refundable,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->objects('refunds', Refund::fromFields(...)),
            $f->objects('refundable', RefundableAmount::fromFields(...)),
        );
    }
}
