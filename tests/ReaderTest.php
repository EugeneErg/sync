<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use Closure;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Reading;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\KeyedHydrator;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Tests\World\Memory;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\Stage;
use EugeneErg\Sync\Topics;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionException;
use stdClass;
use Stringable;
use Throwable;
use EugeneErg\Sync\Attributes\Field;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Attributes\Type;
use Override;

/**
 * What the stories of the protocol leave to an implementation: limits, transactions, the log and the mistakes of a project.
 *
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class ReaderTest extends TestCase
{
    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideMalformedCases')]
    public function testMalformed(string $message, mixed $request): void
    {
        $this->expectException(Malformed::class);
        $this->expectExceptionMessage($message);
        (new Stage(Stage::data(), new Limits(portions: 2)))->read($request);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function provideMalformedCases(): iterable
    {
        $portion = ['name' => 'books', 'select' => new stdClass()];

        yield 'no reads' => ['reads must be an object.', new stdClass()];

        yield 'list of reads' => ['reads must be an object.', ['reads' => [$portion]]];

        yield 'too many' => ['A request holds at most 2 portions.', ['reads' => ['a' => $portion, 'b' => $portion, 'c' => $portion]]];

        yield 'not an object' => ['A portion must be an object with a name.', ['reads' => ['a' => 5]]];

        yield 'no name' => ['A portion must be an object with a name.', ['reads' => ['a' => new stdClass()]]];

        yield 'mark' => ['mark must be a string or null.', ['reads' => ['a' => [...$portion, 'mark' => 5]]]];
    }

    /**
     * @param array<string, mixed> $portion
     *
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideErrorCases')]
    public function testError(string $code, string $detail, array $portion, Limits $limits = new Limits()): void
    {
        $answer = (new Stage(Stage::data(), $limits))->portion($portion);

        self::assertEquals((object) ['kind' => 'error', 'error' => (object) ['code' => $code, 'detail' => $detail]], $answer);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: array<string, mixed>, 3?: Limits}> */
    public static function provideErrorCases(): iterable
    {
        $books = static fn(mixed $select): array => ['name' => 'books', 'select' => $select];
        $reviews = static fn(array $link): array => $books(['reviews' => $link]);
        $record = static fn(string $type, mixed $key): array => ['name' => '$record', 'args' => ['type' => $type, 'key' => $key], 'select' => new stdClass()];
        $title = ['title' => true];
        $text = ['text' => true];

        yield 'select' => ['invalid_select', 'select must be an object.', $books(5)];

        yield 'no select' => ['invalid_select', 'select must be an object.', ['name' => 'books']];

        yield 'false' => ['invalid_select', 'select/title must be true or an object.', $books(['title' => false])];

        yield 'link without select' => ['invalid_select', 'select/reviews must be an object.', $reviews(['page' => ['size' => 1]])];

        yield 'field' => ['unknown_field', "'book' has no field 'pages'.", $books(['x' => ['field' => 'pages']])];

        yield 'number as a field' => ['unknown_field', "'book' has no field 'x'.", $books(['x' => ['field' => 5]])];

        yield 'second name is a field' => ['invalid_select', "select/title: the second name of a link must not be a field of 'book'.", $books(['title' => ['field' => 'reviews', 'select' => $text]])];

        yield 'second name is a link' => ['invalid_select', "select/author: the second name of a link must not be a field of 'book'.", $books(['author' => ['field' => 'reviews', 'select' => $text]])];

        yield 'second name begins with a digit' => ['invalid_select', "select/9x: the second name of a link must not be a field of 'book'.", $books(['9x' => ['field' => 'reviews', 'select' => $text]])];

        yield 'second name is the key' => ['invalid_select', "select/id: the second name of a link must not be a field of 'book'.", $books(['id' => ['field' => 'reviews', 'select' => $text]])];

        yield 'second name is strange' => ['invalid_select', "select/\$: the second name of a link must not be a field of 'book'.", $books(['$' => ['field' => 'reviews', 'select' => $text]])];

        yield 'second name has an end of line' => ['invalid_select', "select/a\n: the second name of a link must not be a field of 'book'.", $books(["a\n" => ['field' => 'reviews', 'select' => $text]])];

        yield 'args of one' => ['invalid_select', 'select/author is one record, it takes no args and no page.', $books(['author' => ['args' => ['a' => 1], 'select' => ['name' => true]]])];

        yield 'page of one' => ['invalid_select', 'select/author is one record, it takes no args and no page.', $books(['author' => ['page' => ['size' => 1], 'select' => ['name' => true]]])];

        yield 'page of a plain list' => ['invalid_select', 'select/editions is a list without pages.', $books(['editions' => ['page' => ['size' => 1], 'select' => ['year' => true]]])];

        yield 'args' => ['invalid_args', 'select/reviews/args must be an object.', $reviews(['args' => 5, 'select' => $text])];

        yield 'args of a read' => ['invalid_args', 'args must be an object.', [...$books($title), 'args' => 5]];

        yield 'args nobody takes' => ['invalid_args', 'This takes no args.', ['name' => 'authors', 'select' => new stdClass(), 'args' => ['a' => 1]]];

        yield 'page' => ['invalid_select', 'select/reviews/page must be an object.', $reviews(['page' => 5, 'select' => $text])];

        yield 'text size' => ['invalid_select', 'page must have a positive size, and the cursors after and until as strings.', [...$books($title), 'page' => ['size' => '5']]];

        yield 'after' => ['invalid_select', 'page must have a positive size, and the cursors after and until as strings.', [...$books($title), 'page' => ['after' => 5]]];

        yield 'until' => ['invalid_select', 'page must have a positive size, and the cursors after and until as strings.', [...$books($title), 'page' => ['until' => 5]]];

        yield 'text repeat' => ['invalid_select', 'select/replies: repeat is a positive number and stands instead of select.', ['name' => 'comments', 'select' => ['replies' => ['repeat' => '5']]]];

        yield 'zero repeat' => ['invalid_select', 'select/replies: repeat is a positive number and stands instead of select.', ['name' => 'comments', 'select' => ['replies' => ['repeat' => 0]]]];

        yield 'repeat and select' => ['invalid_select', 'select/replies: repeat is a positive number and stands instead of select.', ['name' => 'comments', 'select' => ['replies' => ['repeat' => 1, 'select' => $text]]]];

        yield 'repeat of another type' => ['invalid_select', "select/author: only a link of 'book' to itself can be repeated.", $books(['author' => ['repeat' => 1]])];

        yield 'record of no type' => ['invalid_args', 'args/type must name a type whose records can be found by a key.', $record('nothing', '1')];

        yield 'record of no key' => ['invalid_args', 'args/key must be a string.', $record('book', 1)];

        yield 'records in an answer' => ['too_many', 'The answer holds more than 3 records.', $books($title), new Limits(records: 3)];

        yield 'lists of owners' => ['too_many', "'reviews' of 5 records by 3 is more than an answer holds.", $reviews(['page' => ['size' => 3], 'select' => $text]), new Limits(records: 14)];

        yield 'calls of lookups' => ['too_heavy', 'The request needs more than 1 calls of the project: ask for fewer links.', $books(['author' => ['select' => ['best' => ['select' => $title], 'name' => true]], 'reviews' => ['select' => $text]]), new Limits(calls: 1)];

        yield 'calls of the record' => ['too_heavy', 'The request needs more than 1 calls of the project: ask for fewer links.', ['name' => '$record', 'args' => ['type' => 'comment', 'key' => '6'], 'select' => ['parent' => ['select' => $text]]], new Limits(calls: 1)];
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testLimitsAreInclusive(): void
    {
        $answer = (new Stage(Stage::data(), new Limits(records: 9, calls: 1)))->portion(['name' => 'books', 'page' => ['size' => 3], 'select' => ['reviews' => ['page' => ['size' => 3], 'select' => ['text' => true]]]]);

        self::assertSame('full', $answer->kind);

        $answer = (new Stage(Stage::data(), new Limits(portions: 1, records: 5)))->portion(['name' => 'books', 'select' => new stdClass()]);
        self::assertSame('full', $answer->kind);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testPageIsCutToTheLimit(): void
    {
        $stage = new Stage(Stage::data(), new Limits(page: 2, maxPage: 3));
        $size = static fn(stdClass $answer): int => \is_array($answer->root) ? \count($answer->root) : -1;

        self::assertSame(2, $size($stage->portion(['name' => 'books', 'select' => new stdClass()])));
        self::assertSame(3, $size($stage->portion(['name' => 'books', 'select' => new stdClass(), 'page' => ['size' => 100]])));
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testTreeStopsAtTheLimitsAndSaysMore(): void
    {
        $tree = ['name' => 'comments', 'page' => ['size' => 2], 'select' => ['replies' => ['page' => ['size' => 2], 'repeat' => 100]]];
        $more = static function (stdClass $answer): array {
            $more = [];

            foreach (\is_array($answer->refs) ? $answer->refs : [] as $ref) {
                if ($ref instanceof stdClass && $ref->v instanceof stdClass && $ref->v->replies instanceof stdClass) {
                    $more[] = [$ref->k, \count(\is_array($ref->v->replies->items) ? $ref->v->replies->items : []), $ref->v->replies->end, $ref->v->replies->more];
                }
            }

            return $more;
        };

        self::assertSame([['1', 0, null, true], ['2', 0, null, true]], $more((new Stage(Stage::data(), new Limits(records: 2)))->portion($tree)));
        self::assertSame([['1', 2, 'c4', false], ['2', 1, 'c7', false], ['3', 0, null, true], ['4', 0, null, true], ['7', 0, null, true]], $more((new Stage(Stage::data(), new Limits(calls: 1)))->portion($tree)));
        self::assertSame([['1', 2, 'c4', false], ['2', 0, null, true], ['3', 0, null, true], ['4', 0, null, false]], $more((new Stage(Stage::data(), new Limits(records: 4)))->portion($tree)));

        $chain = ['name' => '$record', 'args' => ['type' => 'comment', 'key' => '6'], 'select' => ['parent' => ['repeat' => 9]]];
        $answer = (new Stage(Stage::data(), new Limits(calls: 2)))->portion($chain);
        self::assertEquals([
            (object) ['t' => 'comment', 'k' => '6', 'v' => (object) ['parent' => (object) ['$' => 1]]],
            (object) ['t' => 'comment', 'k' => '5', 'v' => (object) ['parent' => (object) ['more' => true]]],
        ], $answer->refs);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testLookupIsAskedByParts(): void
    {
        $stage = new Stage(Stage::data(), new Limits(lookup: 1));
        $answer = $stage->portion(['name' => 'books', 'select' => ['author' => ['select' => ['name' => true]]]], 'admin');

        self::assertSame('full', $answer->kind);
        self::assertSame(['books' => 1, 'lookup author' => 3], $stage->world->calls);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testWithoutMarksEveryAnswerIsWhole(): void
    {
        $stage = new Stage(Stage::data(), marked: false);
        $read = ['name' => 'book', 'args' => ['id' => '1'], 'select' => ['title' => true]];

        self::assertNull($stage->portion($read)->mark);
        self::assertSame('full', $stage->portion([...$read, 'mark' => 'x'])->kind);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testMarksAreSavedInOneOrderAndProlonged(): void
    {
        $stage = new Stage(Stage::data(), new Limits(mark: 5));
        $read = static fn(string $id, mixed $mark = null): array => ['name' => 'book', 'args' => ['id' => $id], 'select' => ['title' => true], 'mark' => $mark];
        $reads = $stage->read(['reads' => ['a' => $read('1'), 'b' => $read('2'), 'c' => $read('3')]])->reads;
        self::assertInstanceOf(stdClass::class, $reads);

        $marks = array_map(static fn(mixed $answer): string => $answer instanceof stdClass && \is_string($answer->mark) ? $answer->mark : '', array_values(get_object_vars($reads)));
        self::assertMatchesRegularExpression('/^[\w-]{22}$/', $marks[0] ?? '');
        self::assertCount(3, array_unique($marks));

        foreach ([$marks, array_reverse($marks)] as $order) {
            $names = array_combine($marks, ['1', '2', '3']);
            $stage->marks->saved = [];
            $stage->read(['reads' => array_map(static fn(string $mark): array => $read($names[$mark] ?? '', $mark), array_combine(['a', 'b', 'c'], $order))]);
            $sorted = $marks;
            sort($sorted, SORT_STRING);
            self::assertSame(array_map(static fn(string $mark): array => [$mark, 5], $sorted), $stage->marks->saved);
        }
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testMethodsWorkInSavepointsOfOneSnapshot(): void
    {
        $transactions = new class implements UnitOfWork {
            /** @var list<string> */
            public array $log = [];

            #[Override]
            public function snapshot(Closure $work): mixed
            {
                $this->log[] = 'begin';

                try {
                    return $work();
                } finally {
                    $this->log[] = 'end';
                }
            }

            #[Override]
            public function atomic(Closure $work): mixed
            {
                return $work();
            }

            #[Override]
            public function attempt(Closure $work): mixed
            {
                try {
                    $result = $work();
                    $this->log[] = 'done';

                    return $result;
                } catch (Throwable $exception) {
                    $this->log[] = 'rolled back';

                    throw $exception;
                }
            }
        };
        $answer = (new Stage(Stage::data(), work: $transactions))->read(['reads' => ['a' => ['name' => 'broken', 'select' => new stdClass()], 'b' => ['name' => 'authors', 'select' => new stdClass()]]]);

        self::assertSame(['begin', 'rolled back', 'done', 'end'], $transactions->log);

        $transactions->log = [];
        $portion = (new Stage(Stage::data(), work: $transactions))->portion(['name' => 'books', 'page' => ['size' => 2], 'select' => ['title' => true, 'summary' => true]]);
        self::assertSame('full', $portion->kind);
        self::assertSame(['begin', 'done', 'done', 'done', 'done', 'end'], $transactions->log, 'the arguments, the read and two lazy fields');
        self::assertInstanceOf(stdClass::class, $answer->reads);
        self::assertInstanceOf(stdClass::class, $answer->reads->b);
        self::assertSame('full', $answer->reads->b->kind);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testFailuresAreLogged(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string, mixed}> */
            public array $lines = [];

            /** @param array<mixed> $context */
            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $exception = $context['exception'] ?? null;
                $this->lines[] = [$level, (string) $message, $exception instanceof Throwable ? $exception->getMessage() : null];
            }
        };
        $stage = new Stage(Stage::data(), logger: $logger, debug: true);
        $answer = $stage->portion(['name' => 'broken', 'select' => new stdClass()]);
        $stage->portion(['name' => 'secrets', 'select' => new stdClass()]);
        $stage->portion(['name' => 'nothing', 'select' => new stdClass()]);
        $stage->portion(['name' => 'books', 'select' => new stdClass(), 'args' => ['genre' => 5]]);

        self::assertEquals((object) ['code' => 'internal', 'detail' => 'the table is on fire'], $answer->error);
        self::assertSame([
            ['error', 'sync: a reading failed: the table is on fire', 'the table is on fire'],
            ['info', 'sync: a reading was denied: not an admin', 'not an admin'],
        ], $logger->lines);
    }

    /**
     * @param array<string, mixed> $select
     *
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideMistakesOfAProjectCases')]
    public function testMistakesOfAProject(string $detail, Mistakes $project, array $select = [], int $list = 100): void
    {
        $reader = new Reading\Reader(
            Compiler::compile([Mistakes::class]),
            new Reading\Calls(new Services([$project]), new KeyedHydrator(new SimpleHydrator()), null, new NullLogger(), true),
            new Topics(Stage::SECRET),
            new Limits(list: max(1, $list)),
            null,
            new Memory(),
        );
        $answer = $reader->read((object) ['reads' => (object) ['p' => (object) ['name' => 'nodes', 'select' => json_decode(json_encode((object) $select, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR)]]], new Account('anna'));
        $portion = get_object_vars($answer['reads'])['p'] ?? null;
        self::assertIsArray($portion);

        self::assertSame(['code' => 'internal', 'detail' => str_replace('Node', Node::class, $detail)], $portion['error'] ?? null);
    }

    /** @return iterable<string, array{0: string, 1: Mistakes, 2?: array<string, mixed>, 3?: int}> */
    public static function provideMistakesOfAProjectCases(): iterable
    {
        $node = static fn(int|string $id = 1, mixed $other = 2, mixed $value = 'v'): Node => new Node($id, $other, $value);
        $many = ['items' => ['select' => new stdClass()]];
        $paged = ['pages' => ['select' => new stdClass()]];
        $one = ['other' => ['select' => new stdClass()]];

        yield 'not a record' => ['A record of Node is expected, stdClass given.', new Mistakes([new stdClass()])];

        yield 'record without a key' => ['Node::$id holds no key.', new Mistakes([(new ReflectionClass(Node::class))->newInstanceWithoutConstructor()])];

        yield 'too long read' => ["The read 'nodes' gave more than 1 records: take Page and return Slice.", new Mistakes([$node(1), $node(2)]), [], 1];

        yield 'value of another type' => ['Node::$value must be of type decimal, int given.', new Mistakes([$node(value: 5)]), ['value' => true]];

        yield 'link of another type' => ['Node::$other must hold the key of a record, float given.', new Mistakes([$node(other: 1.5)]), $one];

        yield 'lookup gives another' => ['The #[Lookup] of Node gave the record 3, which nobody asked for.', new Mistakes([$node()], [$node(3)]), $one];

        yield 'lookup gives a stranger' => ['A record of Node is expected, stdClass given.', new Mistakes([$node()], [new stdClass()]), $one];

        yield 'list for a page' => ["The #[ListOf(Node, 'pages')] must give a Slice for every owner.", new Mistakes([$node()], lists: [1 => [$node()]]), $paged];

        yield 'number for a page' => ["The #[ListOf(Node, 'pages')] must give a Slice for every owner.", new Mistakes([$node()], lists: [1 => 5]), $paged];

        yield 'slice for a list' => ["The #[ListOf(Node, 'items')] must give a list of records for every owner.", new Mistakes([$node()], lists: [1 => new Reading\Slice([])]), $many];

        yield 'map for a list' => ["The #[ListOf(Node, 'items')] must give a list of records for every owner.", new Mistakes([$node()], lists: [1 => ['a' => $node()]]), $many];

        yield 'numbers in a list' => ["The #[ListOf(Node, 'items')] must give records.", new Mistakes([$node()], lists: [1 => [5]]), $many];

        yield 'list of a stranger' => ["The #[ListOf(Node, 'items')] gave a list for 7, which nobody asked for: return the lists by the keys of their owners.", new Mistakes([$node()], lists: [1 => [], 7 => []]), $many];

        yield 'too long list' => ["The #[ListOf(Node, 'items')] gave more than 1 records: make it paged.", new Mistakes([$node()], lists: [1 => [$node(1), $node(2)]]), $many, 1];

        yield 'text which is not UTF-8' => ['Malformed UTF-8 characters, possibly incorrectly encoded', new Mistakes([$node(value: "\xff")]), ['value' => true]];
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testLinkMayBeHidden(): void
    {
        $node = new Node(1, Reading\Hidden::Value, 'v');
        $reader = new Reading\Reader(Compiler::compile([Mistakes::class]), new Reading\Calls(new Services([new Mistakes([$node])]), new KeyedHydrator(new SimpleHydrator()), null, new NullLogger(), false), new Topics(Stage::SECRET));
        $select = (object) ['other' => (object) ['select' => new stdClass()], 'value' => true];
        $answer = get_object_vars($reader->read((object) ['reads' => (object) ['a' => (object) ['name' => 'nodes', 'select' => $select]]], new Account('anna'))['reads'])['a'] ?? [];

        self::assertIsArray($answer);
        self::assertEquals([['t' => 'node', 'k' => '1', 'v' => (object) ['value' => 'v'], 'x' => ['other']]], $answer['refs'] ?? null);

        $this->expectException(Malformed::class);
        $this->expectExceptionMessage('Malformed UTF-8 characters');
        $reader->read((object) ['reads' => (object) ['a' => (object) ['name' => 'nodes', 'args' => (object) ['a' => "\xff"], 'select' => $select]]], new Account('anna'));
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testErrorOfALinkHurtsOnlyWhoNeedsIt(): void
    {
        $project = new Mistakes([new Node(1, 2, 'v')], [new stdClass()]);
        $reader = new Reading\Reader(Compiler::compile([Mistakes::class]), new Reading\Calls(new Services([$project]), new KeyedHydrator(new SimpleHydrator()), null, new NullLogger(), false), new Topics(Stage::SECRET));
        $select = (object) ['other' => (object) ['select' => new stdClass()], 'items' => (object) ['select' => new stdClass()]];
        $answer = $reader->read((object) ['reads' => (object) ['a' => (object) ['name' => 'nodes', 'select' => $select], 'b' => (object) ['name' => 'nodes', 'select' => (object) ['value' => true]]]], new Account('anna'));
        $kinds = array_map(static fn(mixed $portion): mixed => \is_array($portion) ? $portion['kind'] ?? null : null, get_object_vars($answer['reads']));

        self::assertSame(['a' => 'error', 'b' => 'full'], $kinds);
        self::assertNull($answer['outcomes']);
    }
}

#[Type('node')]
#[Many('items', self::class)]
#[Many('pages', self::class, paged: true)]
final readonly class Node
{
    #[Key]
    public int $id;

    public function __construct(
        int|string $id,
        #[One(self::class)]
        public mixed $other,
        #[Field('decimal')]
        public mixed $value,
    ) {
        $this->id = (int) $id;
    }
}

/** Gives what it was told to, however wrong. */
final readonly class Mistakes
{
    /**
     * @param array<mixed> $nodes
     * @param array<mixed> $found
     * @param array<mixed> $lists
     */
    public function __construct(private array $nodes, private array $found = [], private array $lists = []) {}

    /** @return array<mixed> */
    #[Read('nodes', Node::class)]
    public function nodes(): array
    {
        return $this->nodes;
    }

    /**
     * @param array<int> $ids
     *
     * @return array<mixed>
     */
    #[Lookup(Node::class)]
    public function find(array $ids): array
    {
        return $this->found;
    }

    /**
     * @param array<int> $ids
     *
     * @return array<mixed>
     */
    #[ListOf(Node::class, 'items')]
    public function items(array $ids): array
    {
        return $this->lists;
    }

    /**
     * @param array<int> $ids
     *
     * @return array<mixed>
     */
    #[ListOf(Node::class, 'pages')]
    public function pages(array $ids, Reading\Page $page): array
    {
        return $this->lists;
    }
}
