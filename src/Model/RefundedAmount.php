<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** Completed refunds of an invoice on one network and token. */
final class RefundedAmount
{
    public function __construct(
        public readonly string $network,
        /** Token contract address. */
        public readonly string $token,
        /** Sum of the completed refunds in the token's base units, as a decimal string. */
        public readonly string $amount,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('network'), $f->string('token'), $f->string('amount'));
    }
}
