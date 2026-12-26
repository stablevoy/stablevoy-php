<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** What can still be refunded on one network and token, in the token's base units. */
final class RefundableAmount
{
    public function __construct(
        public readonly string $network,
        /** Token contract address. */
        public readonly string $token,
        public readonly int $tokenDecimals,
        /** Confirmed payments on this network and token. */
        public readonly string $confirmed,
        public readonly string $remaining,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('network'), $f->string('token'), $f->int('tokenDecimals'), $f->amount('confirmed'), $f->amount('remaining'));
    }
}
