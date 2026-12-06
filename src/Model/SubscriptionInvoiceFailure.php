<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** Why a period invoice could not be made (subscription.invoice_failed, and a past_due without an invoice). */
final class SubscriptionInvoiceFailure
{
    public function __construct(
        /** The error code the invoice was refused with, for example networks_unavailable or payout_address_not_set. */
        public readonly string $reason,
        public readonly string $message,
        public readonly \DateTimeImmutable $nextAttemptAt,
        /** After this moment the period counts as unpaid. */
        public readonly \DateTimeImmutable $givesUpAt,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('reason'), $f->string('message'), $f->date('nextAttemptAt'), $f->date('givesUpAt'));
    }
}
