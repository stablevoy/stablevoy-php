<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The last address the buyer gave was on a sanctions list; the refund still waits for another one. */
final class RefundAddressRefusal
{
    public function __construct(
        public readonly string $code,
        public readonly \DateTimeImmutable $at,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('code'), $f->date('at'));
    }
}
