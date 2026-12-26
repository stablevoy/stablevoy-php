<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\Fields;
use Stablevoy\Tests\Support\Vectors;

final class FieldsTest extends TestCase
{
    /**
     * @return iterable<string, array{array<mixed>, \Closure(Fields): mixed, string}>
     */
    public static function wrong(): iterable
    {
        yield 'missing' => [['a' => 1], static fn(Fields $f): mixed => $f->string('b'), 'x.b is missing'];
        yield 'string' => [['a' => 1], static fn(Fields $f): mixed => $f->string('a'), 'x.a is not a string'];
        yield 'nullable string' => [['a' => 1], static fn(Fields $f): mixed => $f->nullableString('a'), 'x.a is not a string or null'];
        yield 'int' => [['a' => '1'], static fn(Fields $f): mixed => $f->int('a'), 'x.a is not a whole number, 0 or more'];
        yield 'nullable int' => [['a' => 1.5], static fn(Fields $f): mixed => $f->nullableInt('a'), 'x.a is not a whole number, 0 or more, or null'];
        yield 'amount' => [['a' => '-1'], static fn(Fields $f): mixed => $f->amount('a'), 'x.a is not an amount in digits'];
        yield 'bool' => [['a' => 1], static fn(Fields $f): mixed => $f->bool('a'), 'x.a is not a boolean'];
        yield 'date' => [['a' => 'yesterday-ish'], static fn(Fields $f): mixed => $f->date('a'), 'x.a is not an ISO 8601 date with a time zone'];
        yield 'list' => [['a' => ['k' => 1]], static fn(Fields $f): mixed => $f->list('a'), 'x.a is not a list'];
        yield 'strings' => [['a' => [1]], static fn(Fields $f): mixed => $f->strings('a'), 'x.a is not a list of strings'];
        yield 'object' => [['a' => [1, 2]], static fn(Fields $f): mixed => $f->object('a'), 'x.a is not a JSON object'];
        yield 'objects' => [['a' => ['k' => 1]], static fn(Fields $f): mixed => $f->objects('a', static fn(Fields $i): int => $i->int('k')), 'x.a is not a list'];
        yield 'objects item' => [['a' => [['k' => 1], 2]], static fn(Fields $f): mixed => $f->objects('a', static fn(Fields $i): int => $i->int('k')), 'x.a[1] is not a JSON object'];
        yield 'objects item field' => [['a' => [['k' => 'z']]], static fn(Fields $f): mixed => $f->objects('a', static fn(Fields $i): int => $i->int('k')), 'x.a[0].k is not a whole number, 0 or more'];
    }

    /**
     * @param array<mixed> $data
     * @param \Closure(Fields): mixed $read
     */
    #[DataProvider('wrong')]
    public function testNamesTheFieldThatIsMissingOrWrong(array $data, \Closure $read, string $message): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);
        $read(Fields::of($data, 'x'));
    }

    public function testReadsNumbersByTheRuleOfEverySdk(): void
    {
        $read = static fn(string $json): Fields => Fields::of((array) json_decode('{"a":' . $json . '}', true, 512, JSON_THROW_ON_ERROR), 'x');
        $accepted = Vectors::section('numbers')['accepted'];
        self::assertIsArray($accepted);
        self::assertNotSame([], $accepted);
        foreach ($accepted as $json => $expected) {
            self::assertSame($expected, $read((string) $json)->int('a'), (string) $json);
            self::assertSame($expected, $read((string) $json)->nullableInt('a'), (string) $json);
        }
        foreach (Vectors::texts('numbers', 'refused') as $json) {
            self::assertRefused(static fn() => $read($json)->int('a'), $json);
        }
    }

    public function testReadsAmountsByTheRuleOfEverySdk(): void
    {
        foreach (Vectors::texts('amounts', 'accepted') as $text) {
            self::assertSame($text, Fields::of(['a' => $text], 'x')->amount('a'));
        }
        foreach (Vectors::texts('amounts', 'refused') as $text) {
            self::assertRefused(static fn() => Fields::of(['a' => $text], 'x')->amount('a'), $text);
        }
    }

    public function testReadsDatesByTheRuleOfEverySdk(): void
    {
        $accepted = Vectors::section('dates')['accepted'];
        self::assertIsArray($accepted);
        self::assertNotSame([], $accepted);
        foreach ($accepted as $text => $milliseconds) {
            self::assertSame($milliseconds, (int) Fields::of(['a' => $text], 'x')->date('a')->format('Uv'), (string) $text);
        }
        foreach (Vectors::texts('dates', 'refused') as $text) {
            self::assertRefused(static fn() => Fields::of(['a' => $text], 'x')->date('a'), $text);
        }
    }

    /** @param \Closure(): mixed $read */
    private static function assertRefused(\Closure $read, string $what): void
    {
        try {
            $read();
        } catch (\JsonException) {
            // NaN and Infinity are no JSON at all, so json_decode refuses them first.
            return;
        } catch (UnexpectedResponseException $e) {
            self::assertStringStartsWith('x.a is not', $e->getMessage());
            return;
        }
        self::fail('Accepted: ' . $what);
    }

    public function testReadsNullsAndDates(): void
    {
        $f = Fields::of(['s' => null, 'i' => null, 'd' => null, 'e' => '2026-10-25T10:00:00.000Z'], 'x');
        self::assertNull($f->nullableString('s'));
        self::assertNull($f->nullableInt('i'));
        self::assertNull($f->nullableDate('d'));
        self::assertSame('2026-10-25', $f->nullableDate('e')?->format('Y-m-d'));
    }

    public function testParsesEachObjectOfAList(): void
    {
        self::assertSame([1, 2], Fields::of(['a' => [['k' => 1], ['k' => 2]]], 'x')->objects('a', static fn(Fields $i): int => $i->int('k')));
        self::assertSame([], Fields::listOf([], 'top', static fn(Fields $i): int => $i->int('k')));
        self::assertSame([3], Fields::listOf([['k' => 3]], 'top', static fn(Fields $i): int => $i->int('k')));
    }

    public function testRefusesATopLevelAnswerThatIsNotAList(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('top is not a list');
        Fields::listOf(['k' => 1], 'top', static fn(Fields $i): int => $i->int('k'));
    }

    public function testRefusesAListWhereAnObjectBelongs(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        Fields::of([1, 2], 'x');
    }
}
