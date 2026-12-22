<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use ArrayObject;
use DateTime;
use DateTimeImmutable;
use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Reading\Choice;
use EugeneErg\Sync\Reading\Cut;
use EugeneErg\Sync\Reading\Items;
use EugeneErg\Sync\Reading\Lazy;
use EugeneErg\Sync\Reading\Page;
use EugeneErg\Sync\Reading\Portion;
use EugeneErg\Sync\Reading\Raw;
use EugeneErg\Sync\Reading\Record;
use EugeneErg\Sync\Reading\Ref;
use EugeneErg\Sync\Reading\Slice;
use EugeneErg\Sync\Reading\Value;
use EugeneErg\Sync\Reading\Values;
use EugeneErg\Sync\Reading\Writer;
use EugeneErg\Sync\Schema\FieldType;
use EugeneErg\Sync\Schema\ValueKind;
use EugeneErg\Sync\Tests\World\Money;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class ValuesTest extends TestCase
{
    #[DataProvider('provideValueCases')]
    public function testValue(mixed $expected, FieldType $type, mixed $value): void
    {
        self::assertEquals($expected, Values::of($type, $value, 'A::$b'));
        self::assertSame(get_debug_type($expected), get_debug_type(Values::of($type, $value, 'A::$b')));
    }

    /** @return iterable<string, array{mixed, FieldType, mixed}> */
    public static function provideValueCases(): iterable
    {
        $money = new FieldType(ValueKind::Object, fields: ['amount' => new FieldType(ValueKind::Decimal)]);

        yield 'null' => [null, new FieldType(ValueKind::Int, true), null];

        yield 'text' => ['', new FieldType(ValueKind::Text), ''];

        yield 'bool' => [false, new FieldType(ValueKind::Bool), false];

        yield 'float' => [1.5, new FieldType(ValueKind::Float), 1.5];

        yield 'int in a float' => [2, new FieldType(ValueKind::Float), 2];

        yield 'largest int' => [9_007_199_254_740_991, new FieldType(ValueKind::Int), 9_007_199_254_740_991];

        yield 'smallest int' => [-9_007_199_254_740_991, new FieldType(ValueKind::Int), -9_007_199_254_740_991];

        yield 'enum' => ['paper', new FieldType(ValueKind::Enum), Kind::Paper];

        yield 'date' => ['2026-02-03', new FieldType(ValueKind::Date), new DateTime('2026-02-03T23:00:00-05:00')];

        yield 'moment' => ['2026-02-04T04:00:00Z', new FieldType(ValueKind::DateTime), new DateTimeImmutable('2026-02-03T23:00:00-05:00')];

        yield 'moment with a part of a second' => ['2026-02-04T04:00:00.000120Z', new FieldType(ValueKind::DateTime), new DateTime('2026-02-03T23:00:00.00012-05:00')];

        yield 'json' => [new Raw([1]), new FieldType(ValueKind::Json, true), [1]];

        yield 'list' => [['1', '2'], new FieldType(ValueKind::List, element: new FieldType(ValueKind::Decimal)), ['1', '2']];

        yield 'object' => [new Value(['amount' => '5']), $money, new Money('5', 'EUR')];
    }

    #[DataProvider('provideWrongValueCases')]
    public function testWrongValue(string $message, FieldType $type, mixed $value): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        Values::of($type, $value, 'A::$b');
    }

    /** @return iterable<string, array{string, FieldType, mixed}> */
    public static function provideWrongValueCases(): iterable
    {
        yield 'null' => ['A::$b must be of type int, null given.', new FieldType(ValueKind::Int), null];

        yield 'int' => ['A::$b is an integer JavaScript cannot hold', new FieldType(ValueKind::Int), 9_007_199_254_740_992];

        yield 'negative int' => ['A::$b is an integer JavaScript cannot hold', new FieldType(ValueKind::Int), -9_007_199_254_740_992];

        yield 'bool' => ['A::$b must be of type bool, int given.', new FieldType(ValueKind::Bool), 1];

        yield 'float' => ['A::$b must be of type float, string given.', new FieldType(ValueKind::Float), '1.5'];

        yield 'enum' => ['A::$b must be of type enum, string given.', new FieldType(ValueKind::Enum), 'paper'];

        yield 'date' => ['A::$b must be of type date, string given.', new FieldType(ValueKind::Date), '2026-02-03'];

        yield 'moment' => ['A::$b must be of type datetime, string given.', new FieldType(ValueKind::DateTime), '2026-02-03'];

        yield 'list' => ['A::$b must be of type list, string given.', $list = new FieldType(ValueKind::List, element: new FieldType(ValueKind::Text)), 'a'];

        yield 'map' => ['A::$b must be of type list, array given.', $list, ['a' => 'b']];

        yield 'item' => ['A::$b[1] must be of type string, int given.', $list, ['a', 5]];

        yield 'object' => ['A::$b must be of type object, array given.', $object = new FieldType(ValueKind::Object, fields: ['amount' => new FieldType(ValueKind::Int), 'none' => new FieldType(ValueKind::Int)]), []];

        yield 'field' => ['A::$b->amount must be of type int, string given.', $object, new Money('5', 'EUR')];

        yield 'no field' => ['A::$b->none must be of type int, null given.', new FieldType(ValueKind::Object, fields: ['none' => new FieldType(ValueKind::Int)]), new stdClass()];
    }

    public function testPlain(): void
    {
        $value = new Value(['a' => new Value(['b' => [new Value([]), 1]]), 'raw' => new Raw([1])]);

        self::assertEquals((object) ['a' => (object) ['b' => [new stdClass(), 1]], 'raw' => [1]], Values::plain($value));
        self::assertNull(Values::plain(null));
    }

    public function testLazyCountsOnce(): void
    {
        $times = new ArrayObject();
        $lazy = Lazy::of(static function () use ($times): null {
            $times->append('counted');

            return null;
        });
        self::assertCount(0, $times);
        self::assertNull($lazy->value());
        self::assertNull($lazy->value());
        self::assertCount(1, $times);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The field was skipped, but the front asks for it: check Selection::has().');
        Lazy::skipped()->value();
    }

    public function testSliceTakesOneMore(): void
    {
        $items = [(object) ['id' => 1], (object) ['id' => 2], (object) ['id' => 3]];
        $cursor = static fn(stdClass $item): string => 'c' . json_encode($item->id);

        self::assertEquals(new Slice([$items[0], $items[1]], 'c2', true), Slice::of($items, new Page(2), $cursor));
        self::assertEquals(new Slice($items, 'c3', false), Slice::of($items, new Page(3), $cursor));
        self::assertEquals(new Slice([], null, false), Slice::of([], new Page(3), $cursor));
    }

    /** @throws JsonException */
    public function testDifferentValuesHaveDifferentHashes(): void
    {
        $record = new Record('book', '1');
        $record->values = ['a' => new Value([])];
        $hidden = clone $record;
        $hidden->hidden = ['a' => 'a'];
        $other = clone $record;
        $other->hidden = ['b' => 'b'];
        $values = [
            null, [], new Value([]), new Value(['a' => 1]), new Value(['a' => new Value([])]), new Value(['a' => []]), new Value(['a' => new Ref(new Record('book', '1'))]), new Value(['a' => new Ref(new Record('book', '2'))]),
            new Items([], null, false), new Items([], null, true), new Items([], 'c1', false), new Items([$first = new Ref(new Record('book', '1'))], null, false), new Items([$first, $first], null, false),
            new Raw(null), new Raw(1), new Raw([]), new Raw(new stdClass()), Cut::More, ['cut' => false], ['a', 'b'], ['b', 'a'],
            new Record('book', '1'), $record, $hidden, $other,
        ];
        $hashes = array_map(Writer::hash(...), $values);

        self::assertCount(\count($values), array_unique($hashes));
        self::assertSame(Canonical::hash(5), Writer::hash(5));
    }

    /** @throws JsonException */
    public function testLongValueIsWrittenOnce(): void
    {
        foreach (['length 63' => 63, 'length 64' => 64] as $length) {
            $value = new Value(['a' => str_repeat('x', $length - 8)]);
            self::assertSame($length, \strlen(Canonical::json($value->fields)));
            $record = new Record('book', '1');
            $record->values = ['one' => $value, 'two' => [clone $value], 'other' => new Value(['a' => str_repeat('y', 100)])];
            $portion = new Portion(null, [], new Choice(stdClass::class), null, null, '');
            $portion->records = [$record->id => $record];
            $portion->root = new Ref($record);
            $answer = Writer::write($portion, $portion->records, true);

            $plain = (object) $value->fields;
            $written = $length === 64 ? ['$' => 1] : $plain;
            self::assertEquals([
                'root' => ['$' => 0],
                'refs' => [
                    ['t' => 'book', 'k' => '1', 'v' => (object) ['one' => $written, 'two' => [$written], 'other' => (object) ['a' => str_repeat('y', 100)]]],
                    ...$length === 64 ? [['v' => $plain]] : [],
                ],
            ], $answer);
        }
    }

    /** @throws JsonException */
    #[DataProvider('provideDataLikeALinkCases')]
    public function testDataLikeALink(string $expected, string $data): void
    {
        $record = new Record('book', '1');
        $record->values = ['raw' => new Raw(json_decode($data, flags: JSON_THROW_ON_ERROR))];
        $portion = new Portion(null, [], new Choice(stdClass::class), null, null, '');
        $portion->records = [$record->id => $record];
        self::assertSame('{"refs":[{"t":"book","k":"1","v":{"raw":' . $expected . '}}]}', json_encode(Writer::write($portion, $portion->records, false), JSON_THROW_ON_ERROR));
    }

    /** @return iterable<array{string, string}> */
    public static function provideDataLikeALinkCases(): iterable
    {
        yield ['{"$$":1}', '{"$":1}'];

        yield ['{"$$$":{"$$":[]}}', '{"$$":{"$":[]}}'];

        yield ['{"$":1,"a":{}}', '{"$":1,"a":{}}'];

        yield ['{"a$":1}', '{"a$":1}'];

        yield ['{"":1}', '{"":1}'];

        yield ['[{"$$":{}}]', '[{"$":{}}]'];

        yield ['[]', '[]'];

        yield ['5', '5'];
    }

    public function testLimitsOfTheSpecification(): void
    {
        self::assertEquals(new Limits(1_048_576, 50, 50, 200, 10_000, 500, 100, 500, 86_400), new Limits());
    }
}
