<?php

declare(strict_types=1);

namespace Stablevoy\Webhook;

use Stablevoy\Model\EventInvoice;
use Stablevoy\Model\Fields;
use Stablevoy\Model\Refund;
use Stablevoy\Model\RefundEventType;
use Stablevoy\Model\Subscription;
use Stablevoy\Model\SubscriptionEventType;
use Stablevoy\Model\SubscriptionInvoiceFailure;

/**
 * A verified webhook. Event types: invoice.paid, invoice.overpaid, invoice.underpaid, invoice.expired,
 * invoice.paid_late, invoice.on_hold, invoice.cancelled, invoice.payment_flagged, the six subscription.* types
 * (SubscriptionEventType), the three refund.* types (RefundEventType), store.payout_attention, store.payout_changed, api_key.leaked,
 * webhook_secret.leaked and webhook.test. invoice.payment_flagged: a payment of a settled invoice was flagged by screening;
 * the invoice keeps its status and the event data holds the payment under 'payment'. subscription.*: $subscription is
 * the subscription; invoice_created and past_due also carry the period invoice in $invoice and its plain link in
 * $checkoutUrl (build the anchored link with CheckoutLink::forEvent()); invoice_failed, and a past_due whose invoice was
 * refused, carry $failure. store.payout_attention: the EVM payout
 * wallet this store uses (its own or the account's) became unconfirmed or is fine again; $invoice is null and
 * $data['payout'] holds status, source ('store' or 'account'), blockedNetworks and dashboardUrl. Re-read Stores::current()
 * for the current state. store.payout_changed: the payout wallet this store uses changed; $data['payout'] holds family,
 * address and source. A shop that anchors its payment links (CheckoutLink) shows the merchant the new wallet to confirm
 * and never takes it from this event. api_key.leaked: GitHub found an API key of the store in public code and it was revoked;
 * webhook_secret.leaked: the same for the webhook signing secret, which the merchant rotates; $invoice is null for both.
 * refund.* (RefundEventType): $refund is the refund and $invoice is null; read the invoice with Invoices::get() and
 * $refund->invoiceId when you need it.
 * One invoice can send several events with a paid status (invoice.paid, then invoice.overpaid when the buyer sends more, and
 * invoice.payment_flagged), each with its own id, and they can arrive out of order. The id only recognises a repeated delivery:
 * give the goods once per $invoice->id, saved in the same transaction as the credit, and compare amountUsdCents with the order.
 */
final class WebhookEvent
{
    /**
     * @param array<mixed> $data the event data as sent
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly \DateTimeImmutable $createdAt,
        /** The invoice of an invoice.* event, or the period invoice of subscription.invoice_created and subscription.past_due; null otherwise. */
        public readonly ?EventInvoice $invoice,
        public readonly array $data,
        /** The subscription of a subscription.* event, null for other types. */
        public readonly ?Subscription $subscription = null,
        /** The plain payment link of the period invoice of a subscription event, null when there is none. Prefer CheckoutLink::forEvent(). */
        public readonly ?string $checkoutUrl = null,
        /** Why a period invoice was refused (subscription.invoice_failed, a past_due without invoice), null otherwise. */
        public readonly ?SubscriptionInvoiceFailure $failure = null,
        /** The refund of a refund.* event, null for other types. */
        public readonly ?Refund $refund = null,
    ) {}

    public static function fromFields(Fields $f): self
    {
        $type = $f->string('type');
        $data = $f->object('data');
        if (RefundEventType::isRefundEvent($type)) {
            return new self($f->string('id'), $type, $f->date('createdAt'), null, $data->raw(), refund: Refund::fromFields($data->object('refund')));
        }
        if (SubscriptionEventType::isSubscriptionEvent($type)) {
            return self::subscriptionEvent($f, $type, $data);
        }
        return new self(
            $f->string('id'),
            $type,
            $f->date('createdAt'),
            str_starts_with($type, 'invoice.') ? EventInvoice::fromFields($data->object('invoice')) : null,
            $data->raw(),
        );
    }

    private static function subscriptionEvent(Fields $f, string $type, Fields $data): self
    {
        [$invoice, $failure] = self::subscriptionEventParts($type, $data);
        return new self(
            $f->string('id'),
            $type,
            $f->date('createdAt'),
            $invoice === null ? null : EventInvoice::fromFields($invoice),
            $data->raw(),
            Subscription::fromFields($data->object('subscription')),
            $invoice?->string('checkoutUrl'),
            $failure === null ? null : SubscriptionInvoiceFailure::fromFields($failure),
        );
    }

    /**
     * The invoice and the failure each known type carries, required where the API always sends them: invoice_created has
     * the invoice, invoice_failed the failure, past_due the invoice or, when it was refused, null and the failure. Other
     * types, including ones a newer API adds, are read as far as they carry them.
     *
     * @return array{0: ?Fields, 1: ?Fields}
     */
    private static function subscriptionEventParts(string $type, Fields $data): array
    {
        switch ($type) {
            case SubscriptionEventType::INVOICE_CREATED:
                return [$data->object('invoice'), null];
            case SubscriptionEventType::INVOICE_FAILED:
                return [null, $data->object('failure')];
            case SubscriptionEventType::PAST_DUE:
                $invoice = $data->nullableObject('invoice');
                return [$invoice, $invoice === null ? $data->object('failure') : null];
            default:
                return [
                    array_key_exists('invoice', $data->raw()) ? $data->nullableObject('invoice') : null,
                    array_key_exists('failure', $data->raw()) ? $data->nullableObject('failure') : null,
                ];
        }
    }
}
