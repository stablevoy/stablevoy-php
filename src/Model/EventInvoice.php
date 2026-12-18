<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * The invoice inside a webhook event. A webhook event is stored when it happens and can be redelivered from the dashboard at
 * any time, so an event recorded before a field existed does not carry it: $source (before 3 November 2026), $pricing
 * (before 19 November 2026), $refundedAmount and $fullyRefunded (before 13 December 2026), $shortfallUsdCents (before the
 * underpayment tolerance). Each of them is null only then, except $pricing, which is also null for an invoice priced in
 * USD; the rest is as in Invoice.
 */
final class EventInvoice extends InvoiceFields
{
    /**
     * @param list<DepositAddress> $depositAddresses
     * @param list<Payment> $payments
     * @param list<RefundedAmount>|null $refundedAmount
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
        public readonly ?InvoiceSource $source,
        public readonly ?InvoicePricing $pricing,
        public readonly ?array $refundedAmount,
        public readonly ?bool $fullyRefunded,
        public readonly ?int $shortfallUsdCents,
    ) {
        parent::__construct($id, $storeId, $status, $amountUsdCents, $feeBps, $invoiceSalt, $externalReference, $returnUrl, $expiresAt, $paidAt, $holdReason, $createdAt, $depositAddresses, $payments);
    }

    public static function fromFields(Fields $f): self
    {
        $carried = static fn(string $key): bool => array_key_exists($key, $f->raw());
        return new self(
            ...self::commonFields($f),
            source: $carried('source') ? self::sourceFrom($f) : null,
            pricing: $carried('pricing') ? self::pricingFrom($f) : null,
            refundedAmount: $carried('refundedAmount') ? self::refundedAmountFrom($f) : null,
            fullyRefunded: $carried('fullyRefunded') ? $f->bool('fullyRefunded') : null,
            shortfallUsdCents: $carried('shortfallUsdCents') ? $f->int('shortfallUsdCents') : null,
        );
    }
}
