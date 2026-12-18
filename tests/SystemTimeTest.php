<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\Http\SystemSleeper;
use Stablevoy\Time\SystemClock;

/** The real clock and sleeper the client uses when none is given. */
final class SystemTimeTest extends TestCase
{
    public function testTheClockAnswersTheSystemTimeInSeconds(): void
    {
        $before = time();
        $now = (new SystemClock())->now();
        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(time(), $now);
    }

    public function testTheSleeperWaitsTheGivenSecondsAndNotAtAllForZero(): void
    {
        $sleeper = new SystemSleeper();
        $start = microtime(true);
        $sleeper->sleep(0);
        self::assertLessThan(0.5, microtime(true) - $start);
        $start = microtime(true);
        $sleeper->sleep(1);
        self::assertGreaterThanOrEqual(0.99, microtime(true) - $start);
    }
}
