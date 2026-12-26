<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The last time the buyer link of a refund was replaced by a new one. */
final class RefundLinkReplacement
{
    public function __construct(
        public readonly \DateTimeImmutable $at,
        /** The API key that asked for the new link; null when it was done in the dashboard. */
        public readonly ?string $apiKeyName,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->date('at'), $f->nullableString('apiKeyName'));
    }
}
