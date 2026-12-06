<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** Status of one billing period (SubscriptionPeriod::$status). */
final class SubscriptionPeriodStatus
{
    /** Its invoice is still being tried; failureReason says why it was refused so far. */
    public const ISSUING = 'issuing';
    public const INVOICED = 'invoiced';
    public const PAID = 'paid';
    public const UNPAID = 'unpaid';
    /** No invoice could be made within 24 hours. */
    public const FAILED = 'failed';
    /** The period passed while the subscription was past due. */
    public const SKIPPED = 'skipped';
}
