<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * Subscription statuses. A status is a plain string, so one added by a newer API version is kept, not lost; compare it
 * with these values. CANCELLED and ENDED are final.
 */
final class SubscriptionStatus
{
    public const ACTIVE = 'active';
    /** A period went unpaid; a second invoice for the same period is open until Subscription::$pastDueUntil. */
    public const PAST_DUE = 'past_due';
    /** See Subscription::$cancelReason. */
    public const CANCELLED = 'cancelled';
    /** The last period of endsAfter or endsAt has ended. */
    public const ENDED = 'ended';
}
