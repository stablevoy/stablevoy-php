<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** One step of an invoice on the payment page. */
final class CheckoutTrailStep
{
    public function __construct(
        /** See CheckoutStep. */
        public readonly string $step,
        /** When the step was first reached. */
        public readonly \DateTimeImmutable $at,
        /** Where the page ran (see CheckoutSurface), only on opened; null otherwise. */
        public readonly ?string $surface,
        /** Why the payment from the wallet failed (see WalletFailureReason), only on wallet_failed; null otherwise or when it was not reported. */
        public readonly ?string $reason,
        /** The key of the network the buyer was paying on, only on wallet_failed and tx_failed; null otherwise or when it was not reported. */
        public readonly ?string $network,
        /** How the wallet was connected (see WalletConnection), only on wallet_failed and tx_failed; null otherwise or when it was not reported. */
        public readonly ?string $connection,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->string('step'),
            $f->date('at'),
            $f->nullableString('surface'),
            $f->nullableString('reason'),
            $f->nullableString('network'),
            $f->nullableString('connection'),
        );
    }
}
