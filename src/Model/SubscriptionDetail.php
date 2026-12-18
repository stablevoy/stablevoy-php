<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** A subscription with its last 24 periods, newest first (Subscriptions::get() and cancel()). */
final class SubscriptionDetail
{
    /**
     * @param list<SubscriptionPeriod> $periods
     */
    public function __construct(
        public readonly Subscription $subscription,
        public readonly array $periods,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            Subscription::fromFields($f),
            $f->objects('periods', SubscriptionPeriod::fromFields(...)),
        );
    }
}
