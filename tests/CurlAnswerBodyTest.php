<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\TestCase;
use Stablevoy\Http\CurlAnswerBody;

final class CurlAnswerBodyTest extends TestCase
{
    public function testTakesPiecesUpToTheLimitAndNotAByteMore(): void
    {
        $body = new CurlAnswerBody(5);
        self::assertSame(3, $body->add('hel'));
        self::assertSame(2, $body->add('lo'));
        self::assertFalse($body->isTooLarge());
        self::assertSame('hello', $body->body());
        self::assertSame(0, $body->add('!'));
        self::assertTrue($body->isTooLarge());
        self::assertSame('hello', $body->body());
    }
}
