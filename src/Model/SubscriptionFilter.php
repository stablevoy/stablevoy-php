<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** Which subscriptions Subscriptions::list() and all() return. Every part is optional and they combine. */
final class SubscriptionFilter
{
    public function __construct(
        /** See SubscriptionStatus. */
        public readonly ?string $status = null,
        /** Exactly this external reference. */
        public readonly ?string $externalReference = null,
        /** Created on or after this UTC day, YYYY-MM-DD. */
        public readonly ?string $createdFrom = null,
    ) {
        if ($createdFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $createdFrom) !== 1) {
            throw new \InvalidArgumentException('createdFrom must be a date as YYYY-MM-DD');
        }
        if ($externalReference !== null) {
            $length = Utf16::length($externalReference);
            if ($length === null || $length < 1 || $length > 200) {
                throw new \InvalidArgumentException('externalReference must be 1 to 200 characters of UTF-8 text');
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter(['status' => $this->status, 'externalReference' => $this->externalReference, 'createdFrom' => $this->createdFrom], static fn(?string $v): bool => $v !== null);
    }
}
