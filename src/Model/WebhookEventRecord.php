<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** A webhook event as Stablevoy keeps it, with its delivery to the store's endpoint. The event your endpoint receives is Webhook\WebhookEvent. */
final class WebhookEventRecord
{
    public const PENDING = 'pending';
    public const DELIVERED = 'delivered';
    public const FAILED = 'failed';

    /**
     * @param list<WebhookDeliveryAttempt> $deliveries
     */
    public function __construct(
        /** The same id the webhook body carries. */
        public readonly string $id,
        public readonly string $type,
        /**
         * PENDING, DELIVERED or FAILED. PENDING with one or more attempts: the endpoint refused the event and it is sent again
         * at nextAttemptAt. FAILED: every retry was used up.
         */
        public readonly string $deliveryStatus,
        public readonly int $attempts,
        public readonly \DateTimeImmutable $nextAttemptAt,
        /** The error of the last failed attempt; null once the event is delivered. */
        public readonly ?string $lastError,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $deliveries,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->string('id'),
            $f->string('type'),
            $f->string('deliveryStatus'),
            $f->int('attempts'),
            $f->date('nextAttemptAt'),
            $f->nullableString('lastError'),
            $f->date('createdAt'),
            $f->objects('deliveries', WebhookDeliveryAttempt::fromFields(...)),
        );
    }
}
