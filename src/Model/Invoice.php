<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** An invoice as the API returns it: every field is there, an answer without one is refused with its path. */
final class Invoice extends InvoiceFields
{
    /**
     * @param list<DepositAddress> $depositAddresses
     * @param list<Payment> $payments
     * @param list<RefundedAmount> $refundedAmount
     */
    public function __construct(
        string $id,
        string $storeId,
        string $status,
        int $amountUsdCents,
        int $feeBps,
        string $invoiceSalt,
        ?string $externalReference,
        ?string $returnUrl,
        \DateTimeImmutable $expiresAt,
        ?\DateTimeImmutable $paidAt,
        ?string $holdReason,
        \DateTimeImmutable $createdAt,
        array $depositAddresses,
        array $payments,
        /** Where the invoice came from; kind 'not_recorded' for invoices made before sources were recorded. */
        public readonly InvoiceSource $source,
        /**
         * The price and rate of an invoice created in another currency than USD (amountUsdCents is that price converted at
         * creation, rounded up to the cent). Null when priced in USD.
         */
        public readonly ?InvoicePricing $pricing,
        /** Completed refunds per network and token; empty when nothing was refunded. */
        public readonly array $refundedAmount,
        /** True when completed refunds cover every confirmed payment in full. A refund never changes the invoice status. */
        public readonly bool $fullyRefunded,
        /**
         * How much less than the amount due a paid invoice was accepted with under the store's underpayment tolerance, in
         * US cents rounded up; 0 when it was paid in full or is not paid.
         */
        public readonly int $shortfallUsdCents,
    ) {
        parent::__construct($id, $storeId, $status, $amountUsdCents, $feeBps, $invoiceSalt, $externalReference, $returnUrl, $expiresAt, $paidAt, $holdReason, $createdAt, $depositAddresses, $payments);
    }

    public static function fromFields(Fields $f): self
    {
        return new self(
            ...self::commonFields($f),
            source: self::sourceFrom($f),
            pricing: self::pricingFrom($f),
            refundedAmount: self::refundedAmountFrom($f),
            fullyRefunded: $f->bool('fullyRefunded'),
            shortfallUsdCents: $f->int('shortfallUsdCents'),
        );
    }
}
