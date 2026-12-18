<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * The fields every invoice has, in an API answer (Invoice) and in a webhook event (EventInvoice). Amounts are integers in
 * US cents.
 */
abstract class InvoiceFields
{
    /**
     * @param list<DepositAddress> $depositAddresses
     * @param list<Payment> $payments
     */
    public function __construct(
        public readonly string $id,
        public readonly string $storeId,
        public readonly string $status,
        /** For an invoice priced in another currency: that price converted at creation, rounded up to the cent. */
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
    ) {}

    /** True once the order can be fulfilled (paid, overpaid or paid late). */
    public function isPaid(): bool
    {
        return InvoiceStatus::isPaid($this->status);
    }

    /**
     * The common fields read from an answer, keyed by constructor parameter name.
     *
     * @return array{id: string, storeId: string, status: string, amountUsdCents: int, feeBps: int, invoiceSalt: string, externalReference: ?string, returnUrl: ?string, expiresAt: \DateTimeImmutable, paidAt: ?\DateTimeImmutable, holdReason: ?string, createdAt: \DateTimeImmutable, depositAddresses: list<DepositAddress>, payments: list<Payment>}
     */
    protected static function commonFields(Fields $f): array
    {
        return [
            'id' => $f->string('id'),
            'storeId' => $f->string('storeId'),
            'status' => $f->string('status'),
            'amountUsdCents' => $f->int('amountUsdCents'),
            'feeBps' => $f->int('feeBps'),
            'invoiceSalt' => $f->string('invoiceSalt'),
            'externalReference' => $f->nullableString('externalReference'),
            'returnUrl' => $f->nullableString('returnUrl'),
            'expiresAt' => $f->date('expiresAt'),
            'paidAt' => $f->nullableDate('paidAt'),
            'holdReason' => $f->nullableString('holdReason'),
            'createdAt' => $f->date('createdAt'),
            'depositAddresses' => $f->objects('depositAddresses', DepositAddress::fromFields(...)),
            'payments' => $f->objects('payments', Payment::fromFields(...)),
        ];
    }

    protected static function pricingFrom(Fields $f): ?InvoicePricing
    {
        $pricing = $f->nullableObject('pricing');
        return $pricing === null ? null : InvoicePricing::fromFields($pricing);
    }

    protected static function sourceFrom(Fields $f): InvoiceSource
    {
        return InvoiceSource::fromNullableFields($f->nullableObject('source'));
    }

    /** @return list<RefundedAmount> */
    protected static function refundedAmountFrom(Fields $f): array
    {
        return $f->objects('refundedAmount', RefundedAmount::fromFields(...));
    }
}
