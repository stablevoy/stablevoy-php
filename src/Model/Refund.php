<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * A refund of a paid invoice. No API key can move funds: the merchant sends it from the store's payout wallet in the
 * Stablevoy dashboard, and refund.completed arrives once the transfer is confirmed.
 */
final class Refund
{
    /**
     * @param list<string> $senders
     * @param list<string>|null $paidFrom
     */
    public function __construct(
        public readonly string $id,
        public readonly string $invoiceId,
        public readonly string $storeId,
        /** See RefundStatus. */
        public readonly string $status,
        public readonly string $network,
        /** The token the refund is paid in, with its contract address on the refund's network. */
        public readonly Token $token,
        /** The exact amount to send, in the token's base units, as a decimal string. */
        public readonly string $amount,
        /** Where the refund goes; null until the buyer gives it. */
        public readonly ?string $refundAddress,
        /** 'buyer_link' or 'merchant'; null until an address is known. */
        public readonly ?string $addressSource,
        public readonly ?RefundAddressRefusal $addressRefusal,
        /** Your one-line reason; never shown to the buyer. */
        public readonly ?string $reason,
        /** 'dashboard' or 'api_key'. */
        public readonly string $createdVia,
        /** The payout wallets a transfer counts from. */
        public readonly array $senders,
        public readonly ?RefundTransfer $transfer,
        public readonly \DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $addressSetAt,
        public readonly ?\DateTimeImmutable $transferSeenAt,
        public readonly ?\DateTimeImmutable $completedAt,
        public readonly ?\DateTimeImmutable $cancelledAt,
        /**
         * The wallets that paid the invoice on this network in this token. Compare $refundAddress with them before the refund is
         * sent: another wallet is possible, but ask the buyer. Null only in a webhook event recorded before the API sent it.
         */
        public readonly ?array $paidFrom = null,
        /** Null when the buyer link was never replaced. */
        public readonly ?RefundLinkReplacement $linkReplacement = null,
        /** Null when nothing was sent from the dashboard yet. */
        public readonly ?RefundSending $sent = null,
    ) {}

    public static function fromFields(Fields $f): self
    {
        $refusal = $f->nullableObject('addressRefusal');
        $transfer = $f->nullableObject('transfer');
        $carried = static fn(string $key): bool => array_key_exists($key, $f->raw());
        $replacement = $carried('linkReplacement') ? $f->nullableObject('linkReplacement') : null;
        $sent = $carried('sent') ? $f->nullableObject('sent') : null;
        return new self(
            $f->string('id'),
            $f->string('invoiceId'),
            $f->string('storeId'),
            $f->string('status'),
            $f->string('network'),
            Token::fromFields($f->object('token')),
            $f->amount('amount'),
            $f->nullableString('refundAddress'),
            $f->nullableString('addressSource'),
            $refusal === null ? null : RefundAddressRefusal::fromFields($refusal),
            $f->nullableString('reason'),
            $f->string('createdVia'),
            $f->strings('senders'),
            $transfer === null ? null : RefundTransfer::fromFields($transfer),
            $f->date('createdAt'),
            $f->nullableDate('addressSetAt'),
            $f->nullableDate('transferSeenAt'),
            $f->nullableDate('completedAt'),
            $f->nullableDate('cancelledAt'),
            $carried('paidFrom') ? $f->strings('paidFrom') : null,
            $replacement === null ? null : RefundLinkReplacement::fromFields($replacement),
            $sent === null ? null : RefundSending::fromFields($sent),
        );
    }
}
