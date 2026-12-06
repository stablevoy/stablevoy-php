<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The unit of a billing interval; intervalCount says how many of them make one period. */
final class SubscriptionInterval
{
    public const DAY = 'day';
    public const WEEK = 'week';
    public const MONTH = 'month';
    public const YEAR = 'year';

    public const ALL = [self::DAY, self::WEEK, self::MONTH, self::YEAR];
}
