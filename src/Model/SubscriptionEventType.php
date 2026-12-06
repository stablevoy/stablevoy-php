<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The webhook event types of subscriptions. Each carries the subscription; see WebhookEvent for the other fields. */
final class SubscriptionEventType
{
    /** A period invoice was made: send the buyer its payment link (CheckoutLink::forEvent()). Not sent for the first period, which is in the create answer. */
    public const INVOICE_CREATED = 'subscription.invoice_created';
    /** A period invoice was refused ($failure); it is tried again for 24 hours. Sent once per new reason. */
    public const INVOICE_FAILED = 'subscription.invoice_failed';
    /** A period went unpaid. $invoice is the second invoice for the same period, or null with $failure when it was refused. */
    public const PAST_DUE = 'subscription.past_due';
    /** A past-due period was paid; the subscription is active again. */
    public const RECOVERED = 'subscription.recovered';
    /** See Subscription::$cancelReason. */
    public const CANCELLED = 'subscription.cancelled';
    public const ENDED = 'subscription.ended';

    /** True for every subscription.* event type, including ones a newer API adds. */
    public static function isSubscriptionEvent(string $type): bool
    {
        return str_starts_with($type, 'subscription.');
    }
}
