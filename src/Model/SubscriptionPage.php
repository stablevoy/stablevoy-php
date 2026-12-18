<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** One page of subscriptions, newest first; pass nextCursor to get the next page, null on the last one. */
final class SubscriptionPage
{
    /**
     * @param list<Subscription> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly ?string $nextCursor,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->objects('items', Subscription::fromFields(...)),
            $f->nullableString('nextCursor'),
        );
    }
}
