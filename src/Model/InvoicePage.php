<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** One page of invoices, newest first; pass nextCursor to get the next page, null on the last one. */
final class InvoicePage
{
    /**
     * @param list<Invoice> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly ?string $nextCursor,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->objects('items', Invoice::fromFields(...)),
            $f->nullableString('nextCursor'),
        );
    }
}
