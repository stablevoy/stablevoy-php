<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** An invoice as the API returns it. Amounts are integers in US cents. */
final class Invoice
{
    /**
     * @param list<DepositAddress> $depositAddresses
     * @param list<Payment> $payments
     * @param list<RefundedAmount>|null $refundedAmount
     */
    public function __construct(
        public readonly string $id,
        public readonly string $storeId,
        public readonly string $status,
        public readonly int $amountUsdCents,
        public readonly int $feeBps,
        public readonly string $invoiceSalt,
        public readonly ?string $externalReference,
        public readonly ?string $returnUrl,
        public readonly \DateTimeImmutable $expiresAt,
        public readonly ?\DateTimeImmutable $paidAt,
        public readonly ?string $holdReason,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $depositAddresses,
        public readonly array $payments,
        /** Where the invoice came from; null only on invoices from an API older than 31 October 2026 and on webhook events recorded before 3 November 2026, which did not carry it. */
        public readonly ?InvoiceSource $source = null,
        /**
         * The price and rate of an invoice created in another currency than USD (amountUsdCents is that price converted at
         * creation, rounded up to the cent). Null when priced in USD, and on webhook events recorded before 19 November 2026.
         */
        public readonly ?InvoicePricing $pricing = null,
        /** Completed refunds per network and token; empty when nothing was refunded. Null on invoices and events from before 13 December 2026. */
        public readonly ?array $refundedAmount = null,
        /** True when completed refunds cover every confirmed payment in full. A refund never changes the invoice status. Null like $refundedAmount. */
        public readonly ?bool $fullyRefunded = null,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self(
            $f->string('id'),
            $f->string('storeId'),
            $f->string('status'),
            $f->int('amountUsdCents'),
            $f->int('feeBps'),
            $f->string('invoiceSalt'),
            $f->nullableString('externalReference'),
            $f->nullableString('returnUrl'),
            $f->date('expiresAt'),
            $f->nullableDate('paidAt'),
            $f->nullableString('holdReason'),
            $f->date('createdAt'),
            array_map(
                static fn(mixed $item, int $i): DepositAddress => DepositAddress::fromFields(Fields::of($item, $f->path('depositAddresses') . "[$i]")),
                $f->list('depositAddresses'),
                array_keys($f->list('depositAddresses')),
            ),
            array_map(
                static fn(mixed $item, int $i): Payment => Payment::fromFields(Fields::of($item, $f->path('payments') . "[$i]")),
                $f->list('payments'),
                array_keys($f->list('payments')),
            ),
            array_key_exists('source', $f->raw()) ? InvoiceSource::fromNullableFields($f->raw()['source'] === null ? null : $f->object('source')) : null,
            array_key_exists('pricing', $f->raw()) && $f->raw()['pricing'] !== null ? InvoicePricing::fromFields($f->object('pricing')) : null,
            array_key_exists('refundedAmount', $f->raw()) ? self::refundedAmount($f) : null,
            array_key_exists('fullyRefunded', $f->raw()) ? $f->bool('fullyRefunded') : null,
        );
    }

    /**
     * @return list<RefundedAmount>
     */
    private static function refundedAmount(Fields $f): array
    {
        $items = $f->list('refundedAmount');
        return array_map(static fn(mixed $item, int $i): RefundedAmount => RefundedAmount::fromFields(Fields::of($item, $f->path('refundedAmount') . "[$i]")), $items, array_keys($items));
    }

    /** True once the order can be fulfilled (paid, overpaid or paid late). */
    public function isPaid(): bool
    {
        return InvoiceStatus::isPaid($this->status);
    }
}
