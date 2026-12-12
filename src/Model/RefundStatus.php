<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * Refund statuses. A status is a plain string, so one added by a newer API version is kept, not lost; compare it with
 * these values. COMPLETED and CANCELLED are final.
 */
final class RefundStatus
{
    /** Waits for the buyer to give the address on the refund page (CreatedRefund::$refundUrl). */
    public const AWAITING_ADDRESS = 'awaiting_address';
    /** The address is known: the merchant sends the refund from the payout wallet in the Stablevoy dashboard. */
    public const AWAITING_TRANSFER = 'awaiting_transfer';
    /** The transfer was seen on chain and waits for the network's confirmations. */
    public const CONFIRMING = 'confirming';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
}
