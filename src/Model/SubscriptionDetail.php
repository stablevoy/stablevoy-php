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
        $periods = $f->list('periods');
        return new self(
            Subscription::fromFields($f),
            array_map(static fn(mixed $item, int $i): SubscriptionPeriod => SubscriptionPeriod::fromFields(Fields::of($item, $f->path('periods') . "[$i]")), $periods, array_keys($periods)),
        );
    }
}
