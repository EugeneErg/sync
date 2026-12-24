<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use DateTimeImmutable;
use DateTimeInterface;
use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Tests\World\BookView;
use EugeneErg\Sync\Tests\World\EditionView;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class SimpleHydratorTest extends TestCase
{
    /** @throws InvalidArguments */
    public function testBuilds(): void
    {
        $given = (new SimpleHydrator())->hydrate(Everything::class, [
            'text' => 'a', 'int' => 1, 'float' => 2, 'bool' => false, 'list' => [1], 'kind' => 'paper',
            'moment' => '2026-02-03T04:05:06+03:00', 'day' => '2026-02-03', 'inner' => (object) ['value' => 5], 'book' => '7', 'anything' => null,
        ]);

        self::assertEquals(new Everything('a', 1, 2.0, false, [1], Kind::Paper, new DateTimeImmutable('2026-02-03T04:05:06+03:00'), new DateTimeImmutable('2026-02-03'), new Inner(5), 7, null, null, 'default'), $given);
        self::assertEquals(new KeyedMany([5, 7], ['5', 'a']), (new SimpleHydrator())->hydrate(KeyedMany::class, ['value' => ['5', '7'], 'texts' => ['5', 'a']]));
        self::assertSame(2.0, $given->float);
        self::assertInstanceOf(stdClass::class, (new SimpleHydrator())->hydrate(stdClass::class, []));
    }

    /** @throws JsonException */
    public function testDescribesWhatItBuilds(): void
    {
        $hydrator = new SimpleHydrator();
        $dates = '"anyOf":[{"format":"date"},{"format":"date-time"}]';

        self::assertJsonStringEqualsJsonString('{"type":"object","properties":{
            "text":{"type":"string"},"int":{"type":"integer"},"float":{"type":"number"},"bool":{"type":"boolean"},"list":{"type":"array"},
            "kind":{"enum":["paper"]},"moment":{"type":"string",' . $dates . '},"day":{"type":"string",' . $dates . '},
            "inner":{"type":"object","properties":{"value":{"type":"integer"}},"required":["value"],"additionalProperties":false},
            "book":{"type":"integer"},"anything":true,"nothing":{"type":["string","null"]},"default":{"type":"string"}
        },"required":["text","int","float","bool","list","kind","moment","day","inner","book","anything"],"additionalProperties":false}', json_encode($hydrator->describe(Everything::class)->data, JSON_THROW_ON_ERROR));
        self::assertSame('{"type":"object","properties":{},"additionalProperties":false}', json_encode($hydrator->describe(stdClass::class)->data, JSON_THROW_ON_ERROR));
        self::assertSame(
            '{"type":"object","properties":{"a":{"type":["object","null"],"properties":{"value":{"type":"integer"}},"required":["value"],"additionalProperties":false},"b":{"enum":["paper",null]}},"required":["a","b"],"additionalProperties":false}',
            json_encode($hydrator->describe(Perhaps::class)->data, JSON_THROW_ON_ERROR),
        );
    }

    /** @param class-string $class */
    #[DataProvider('provideDoesNotDescribeWhatItDoesNotBuildCases')]
    public function testDoesNotDescribeWhatItDoesNotBuild(string $class, string $message): void
    {
        $hydrator = new SimpleHydrator();

        foreach ([1, 2] as $time) {
            try {
                $hydrator->describe($class);
                self::fail("It was described at the time {$time}.");
            } catch (LogicException $exception) {
                self::assertSame($message, str_replace(__NAMESPACE__ . '\\', '', $exception->getMessage()));
            }
        }
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function provideDoesNotDescribeWhatItDoesNotBuildCases(): iterable
    {
        yield 'two types' => [Union::class, 'Union::$value must have one type.'];

        yield 'an unknown type' => [Strange::class, 'Strange::$value has the type iterable, which a simple hydrator does not build.'];

        yield 'itself' => [Endless::class, 'Endless holds itself, which a simple hydrator does not describe.'];
    }

    /** @param array<string, string> $violations */
    #[DataProvider('provideInvalidCases')]
    public function testInvalid(mixed $value, string $class, array $violations): void
    {
        self::assertTrue(class_exists($class));

        try {
            (new SimpleHydrator())->hydrate($class, \is_array($value) ? array_combine(array_map(strval(...), array_keys($value)), $value) : ['value' => $value]);
        } catch (InvalidArguments $exception) {
            self::assertSame($violations, array_column(array_map(static fn(Violation $violation): array => ["{$violation->pointer} {$violation->code}", $violation->detail], $exception->violations), 1, 0));

            return;
        }

        self::fail('It was taken.');
    }

    /** @return iterable<string, array{mixed, class-string, array<string, string>}> */
    public static function provideInvalidCases(): iterable
    {
        $type = static fn(string $name): array => ['/value type' => "It must be of type {$name}."];

        yield 'required and unknown' => [['value2' => 1, 'more' => 2], Inner::class, ['/value required' => 'It is required.', '/value2 unknown' => 'There is no such argument.', '/more unknown' => 'There is no such argument.']];

        yield 'int' => ['5', Inner::class, $type('int')];

        yield 'float is not int' => [5.0, Inner::class, $type('int')];

        yield 'null' => [null, Inner::class, $type('int')];

        yield 'text' => [5, One::class, $type('string')];

        yield 'float' => ['5', Fraction::class, $type('float')];

        yield 'bool' => [1, Flag::class, $type('bool')];

        yield 'array' => [new stdClass(), Many::class, $type('array')];

        yield 'enum' => ['wood', OfKind::class, $type('enum, one of its values')];

        yield 'object' => [5, Outer::class, $type('object')];

        yield 'inner' => [(object) ['value' => 'a', 'x' => 1], Outer::class, ['/value/value type' => 'It must be of type int.', '/value/x unknown' => 'There is no such argument.']];

        yield 'key is not text' => [5, Keyed::class, $type('int')];

        yield 'keys are not a list' => ['5', KeyedMany::class, $type('array')];

        yield 'one of the keys' => [['value' => ['5', 5, '05'], 'texts' => ['a']], KeyedMany::class, ['/value/1 type' => 'It must be of type int.', '/value/2 type' => 'It must be of type int.']];

        yield 'text keys' => [['value' => [], 'texts' => ['a', 5.5]], KeyedMany::class, ['/texts/1 type' => 'It must be of type string.']];

        yield 'key is not canonical' => ['05', Keyed::class, $type('int')];

        foreach (['5', 5, 'tomorrow', '2026-02-30', '2026-02-03T25:00:00Z', '2026-02-03T24:00:00Z', "2026-02-03\n", ' 2026-02-03', '2026-02-03T04:05:06'] as $moment) {
            yield 'moment ' . json_encode($moment) => [$moment, Moment::class, $type('date')];
        }
    }

    /** @throws InvalidArguments */
    #[DataProvider('provideMistakeOfAProjectCases')]
    public function testMistakeOfAProject(string $class, string $message): void
    {
        self::assertTrue(class_exists($class));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        (new SimpleHydrator())->hydrate($class, ['value' => 'a']);
    }

    /** @return iterable<array{class-string, string}> */
    public static function provideMistakeOfAProjectCases(): iterable
    {
        yield [Union::class, Union::class . '::$value must have one type.'];

        yield [Strange::class, Strange::class . '::$value has the type iterable, which a simple hydrator does not build.'];

        yield [Closed::class, Closed::class . ' cannot be built from arguments: Access to non-public constructor'];
    }

    /** @throws InvalidArguments */
    public function testMessageNamesEveryViolation(): void
    {
        $this->expectException(InvalidArguments::class);
        $this->expectExceptionMessage('/value: It is required.; /x: There is no such argument.');
        (new SimpleHydrator())->hydrate(Inner::class, ['x' => 1]);
    }
}

final readonly class Everything
{
    /** @param list<mixed> $list */
    public function __construct(
        public string $text,
        public int $int,
        public float $float,
        public bool $bool,
        public array $list,
        public Kind $kind,
        public DateTimeImmutable $moment,
        public DateTimeInterface $day,
        public Inner $inner,
        #[KeyOf(BookView::class)]
        public int $book,
        public mixed $anything,
        public ?string $nothing = null,
        public string $default = 'default',
    ) {}
}
final readonly class Inner
{
    public function __construct(public int $value) {}
}
final readonly class Outer
{
    public function __construct(public Inner $value) {}
}
final readonly class One
{
    public function __construct(public string $value) {}
}
final readonly class Fraction
{
    public function __construct(public float $value) {}
}
final readonly class Flag
{
    public function __construct(public bool $value) {}
}
final readonly class Many
{
    /** @param list<mixed> $value */
    public function __construct(public array $value) {}
}
final readonly class OfKind
{
    public function __construct(public Kind $value) {}
}
final readonly class Moment
{
    public function __construct(public DateTimeImmutable $value) {}
}
final readonly class Keyed
{
    public function __construct(#[KeyOf(BookView::class)] public int $value) {}
}
final readonly class Union
{
    public function __construct(public int|string $value) {}
}
final readonly class Strange
{
    /** @param iterable<mixed> $value */
    public function __construct(public iterable $value) {}
}
final class Closed
{
    private function __construct(public readonly string $value) {}

    public static function make(): self
    {
        return new self('');
    }
}

final readonly class KeyedMany
{
    /**
     * @param list<int>    $value
     * @param list<string> $texts
     */
    public function __construct(#[KeyOf(BookView::class)] public array $value, #[KeyOf(EditionView::class)] public array $texts = []) {}
}

final readonly class Perhaps
{
    public function __construct(public ?Inner $a, public ?Kind $b) {}
}

final readonly class Endless
{
    public function __construct(public ?Round $next = null) {}
}

final readonly class Round
{
    public function __construct(public ?Endless $next = null) {}
}
