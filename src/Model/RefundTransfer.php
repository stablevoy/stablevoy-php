<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The transfer that pays a refund, once seen on chain. */
final class RefundTransfer
{
    public function __construct(
        public readonly string $txHash,
        public readonly string $from,
        public readonly int $blockNumber,
        public readonly string $explorerUrl,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('txHash'), $f->string('from'), $f->int('blockNumber'), $f->string('explorerUrl'));
    }
}
