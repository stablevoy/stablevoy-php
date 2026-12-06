<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * A subscription billed by invoice: each period Stablevoy makes an invoice the buyer pays by hand, and the shop sends the
 * buyer its payment link. Nothing is charged automatically.
 */
final class Subscription
{
    public function __construct(
        public readonly string $id,
        public readonly string $storeId,
        public readonly ?string $externalReference,
        public readonly SubscriptionPrice $price,
        /** See SubscriptionInterval. */
        public readonly string $interval,
        public readonly int $intervalCount,
        /** Minutes the buyer has to pay each period invoice; null: the store's payment window. */
        public readonly ?int $paymentWindowMinutes,
        public readonly \DateTimeImmutable $startsAt,
        /** Number of periods after which it ends; null: no such end. */
        public readonly ?int $endsAfter,
        public readonly ?\DateTimeImmutable $endsAt,
        /** See SubscriptionStatus. */
        public readonly string $status,
        /** Cancelled at the end of the current period: no further period is made. */
        public readonly bool $cancelAtPeriodEnd,
        public readonly ?\DateTimeImmutable $cancelledAt,
        /** See SubscriptionCancelReason; null unless cancelled. */
        public readonly ?string $cancelReason,
        public readonly ?\DateTimeImmutable $pastDueSince,
        /** Until when the past-due period can still be paid; then the subscription is cancelled with payment_failed. */
        public readonly ?\DateTimeImmutable $pastDueUntil,
        public readonly ?\DateTimeImmutable $endedAt,
        public readonly int $nextPeriodIndex,
        /** When the next period invoice is made; null when no further period will be. */
        public readonly ?\DateTimeImmutable $nextPeriodAt,
        public readonly ?string $returnUrl,
        public readonly \DateTimeImmutable $createdAt,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->string('id'),
            $f->string('storeId'),
            $f->nullableString('externalReference'),
            SubscriptionPrice::fromFields($f->object('price')),
            $f->string('interval'),
            $f->int('intervalCount'),
            $f->nullableInt('paymentWindowMinutes'),
            $f->date('startsAt'),
            $f->nullableInt('endsAfter'),
            $f->nullableDate('endsAt'),
            $f->string('status'),
            $f->bool('cancelAtPeriodEnd'),
            $f->nullableDate('cancelledAt'),
            $f->nullableString('cancelReason'),
            $f->nullableDate('pastDueSince'),
            $f->nullableDate('pastDueUntil'),
            $f->nullableDate('endedAt'),
            $f->int('nextPeriodIndex'),
            $f->nullableDate('nextPeriodAt'),
            $f->nullableString('returnUrl'),
            $f->date('createdAt'),
        );
    }
}
