<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * How much less than the amount due a store accepts on EVM networks (set in the dashboard, read only here). The smaller
 * of the two applies; 0 and 0 means an exact payment is needed. Tron invoices always need the exact amount.
 */
final class UnderpaymentTolerance
{
    public function __construct(
        /** Share of the amount due, in basis points (100 is 1%). */
        public readonly int $percentBps,
        /** Ceiling in US cents. */
        public readonly int $maxUsdCents,
        /** The highest percentBps the platform allows. */
        public readonly int $capPercentBps,
        /** The highest maxUsdCents the platform allows. */
        public readonly int $capUsdCents,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->int('percentBps'), $f->int('maxUsdCents'), $f->int('capPercentBps'), $f->int('capUsdCents'));
    }
}
