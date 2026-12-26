<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\Model\InvoiceFilter;
use Stablevoy\Model\SubscriptionFilter;
use Stablevoy\Model\SummaryRange;
use Stablevoy\Model\UtcDay;

final class UtcDayTest extends TestCase
{
    public function testKnowsTheDaysOfTheCalendar(): void
    {
        foreach (['2026-12-26', '2028-02-29', '0001-01-01'] as $day) {
            self::assertTrue(UtcDay::isValid($day), $day);
        }
        foreach (['2026-02-29', '2026-02-31', '2026-13-01', '2026-00-10', '0000-01-01', '2026-1-01', "2026-01-01\n", '2026-01-01T00:00:00Z', ''] as $day) {
            self::assertFalse(UtcDay::isValid($day), $day);
        }
    }

    public function testEveryFilterRefusesADayThatDoesNotExist(): void
    {
        $filters = [
            static fn() => SummaryRange::query(null, '2026-02-31', '2026-03-31'),
            static fn() => new InvoiceFilter(createdFrom: '2026-02-31'),
            static fn() => new SubscriptionFilter(createdFrom: '2026-02-31'),
        ];
        $refused = 0;
        foreach ($filters as $make) {
            try {
                $make();
            } catch (\InvalidArgumentException) {
                $refused++;
            }
        }
        self::assertSame(3, $refused);
    }
}
