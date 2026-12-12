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
        $refunds = $f->list('refunds');
        $refundable = $f->list('refundable');
        return new self(
            array_map(static fn(mixed $item, int $i): Refund => Refund::fromFields(Fields::of($item, $f->path('refunds') . "[$i]")), $refunds, array_keys($refunds)),
            array_map(static fn(mixed $item, int $i): RefundableAmount => RefundableAmount::fromFields(Fields::of($item, $f->path('refundable') . "[$i]")), $refundable, array_keys($refundable)),
        );
    }
}
