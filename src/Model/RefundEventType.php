<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The webhook event types of refunds. They carry the refund and no invoice; see WebhookEvent. */
final class RefundEventType
{
    /** The buyer gave the address: the merchant can send the refund from the payout wallet in the dashboard. */
    public const ADDRESS_PROVIDED = 'refund.address_provided';
    /** The refund transfer has the network's confirmations: record the refund in the shop now. */
    public const COMPLETED = 'refund.completed';
    public const CANCELLED = 'refund.cancelled';

    /** True for every refund.* event type, including ones a newer API adds. */
    public static function isRefundEvent(string $type): bool
    {
        return str_starts_with($type, 'refund.');
    }
}
