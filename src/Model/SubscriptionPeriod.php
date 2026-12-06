<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** One billing period, with its invoices. */
final class SubscriptionPeriod
{
    /**
     * @param list<SubscriptionPeriodInvoice> $invoices
     */
    public function __construct(
        public readonly int $index,
        public readonly \DateTimeImmutable $start,
        public readonly \DateTimeImmutable $end,
        /** See SubscriptionPeriodStatus. */
        public readonly string $status,
        /** Error code of the last refusal of its invoice, for example networks_unavailable; null when none. */
        public readonly ?string $failureReason,
        public readonly ?string $failureMessage,
        public readonly int $attempts,
        public readonly array $invoices,
    ) {}

    public static function fromFields(Fields $f): self
    {
        $invoices = $f->list('invoices');
        return new self(
            $f->int('index'),
            $f->date('start'),
            $f->date('end'),
            $f->string('status'),
            $f->nullableString('failureReason'),
            $f->nullableString('failureMessage'),
            $f->int('attempts'),
            array_map(static fn(mixed $item, int $i): SubscriptionPeriodInvoice => SubscriptionPeriodInvoice::fromFields(Fields::of($item, $f->path('invoices') . "[$i]")), $invoices, array_keys($invoices)),
        );
    }
}
