<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The last transaction sent for a refund from the dashboard. It may still fail: the refund is paid only once $transfer is set. */
final class RefundSending
{
    public function __construct(
        public readonly string $txHash,
        public readonly \DateTimeImmutable $at,
        public readonly string $explorerUrl,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('txHash'), $f->date('at'), $f->string('explorerUrl'));
    }
}
