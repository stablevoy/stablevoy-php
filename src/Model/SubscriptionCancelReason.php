<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** Why a subscription was cancelled (Subscription::$cancelReason). */
final class SubscriptionCancelReason
{
    /** Cancelled through the API or the dashboard. */
    public const SHOP = 'shop';
    /** Past due for longer than the dunning window. */
    public const PAYMENT_FAILED = 'payment_failed';
    /** The store was archived. */
    public const STORE_ARCHIVED = 'store_archived';
}
