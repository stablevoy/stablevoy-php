<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** One attempt to deliver a webhook event to the store's endpoint. */
final class WebhookDeliveryAttempt
{
    public function __construct(
        /** 1 for the first attempt. */
        public readonly int $attempt,
        /** The HTTP status the endpoint answered; null when it could not be reached. */
        public readonly ?int $statusCode,
        /** Why the attempt failed, such as "Endpoint answered HTTP 403"; null when it was delivered. */
        public readonly ?string $error,
        public readonly int $durationMs,
        public readonly \DateTimeImmutable $attemptedAt,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->int('attempt'),
            $f->nullableInt('statusCode'),
            $f->nullableString('error'),
            $f->int('durationMs'),
            $f->date('attemptedAt'),
        );
    }
}
