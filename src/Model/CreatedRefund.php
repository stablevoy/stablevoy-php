<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The answer to creating a refund. */
final class CreatedRefund
{
    public function __construct(
        public readonly Refund $refund,
        /**
         * The page where the buyer gives the address: send it to the buyer. Shown only in this answer; null when you gave
         * the address, and on a repeated request with the same idempotency key (get a new one with Refunds::newLink()).
         */
        public readonly ?string $refundUrl,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(Refund::fromFields($f->object('refund')), $f->nullableString('refundUrl'));
    }
}
