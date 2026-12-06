<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The answer to creating a subscription. */
final class CreatedSubscription
{
    public function __construct(
        public readonly Subscription $subscription,
        /** The invoice of the first period, with its checkoutUrl, when the subscription starts now; null when it starts later. */
        public readonly ?CreatedInvoice $invoice,
        /** True when the idempotency key matched an earlier request and that subscription is returned. */
        public readonly bool $replayed,
    ) {}

    public static function fromFields(Fields $f): self
    {
        $invoice = $f->nullableObject('invoice');
        return new self(Subscription::fromFields($f->object('subscription')), $invoice === null ? null : CreatedInvoice::fromFields($invoice), $f->bool('replayed'));
    }
}
