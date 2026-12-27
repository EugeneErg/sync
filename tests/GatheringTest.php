<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Reading\Calls;
use EugeneErg\Sync\Reading\Context;
use EugeneErg\Sync\Reading\Reader;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\KeyedHydrator;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Tests\World\Library;
use EugeneErg\Sync\Tests\World\Memory;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\Shelf;
use EugeneErg\Sync\Tests\World\Stage;
use EugeneErg\Sync\Topics;
use JsonException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionException;
use stdClass;

/**
 * What a project is asked for and how many times.
 *
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class GatheringTest extends TestCase
{
    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testKeysWhichAreTextsStayTexts(): void
    {
        $library = new Library([new Shelf('5', '6', '7'), new Shelf('a:b:c', '05'), new Shelf('6'), new Shelf('05')], ['5' => ['6'], 'a:b:c' => ['05']]);
        $answer = self::read($library, ['a' => ['all', ['next' => ['select' => []], 'box' => ['select' => []], 'shelves' => ['select' => []], 'pages' => ['select' => []]]]]);

        self::assertSame([
            ['all', null],
            ['boxesByKeys', ['7']],
            ['shelvesOfShelves', ['5', 'a:b:c', '6', '05']],
            ['pages', ['5', 'a:b:c', '6', '05']],
        ], $library->calls);
        self::assertSame(['5', 'a:b:c', '6', '05', '7'], self::keys($answer['a'] ?? null));

        $library = new Library([new Shelf('1', '5'), new Shelf('2', 'x'), new Shelf('5'), new Shelf('x')]);
        $answer = self::read($library, ['a' => ['$record', ['next' => ['select' => []]], ['type' => 'shelf', 'key' => '1']], 'b' => ['$record', ['next' => ['select' => []]], ['type' => 'shelf', 'key' => '2']]]);
        self::assertSame([['shelvesByKeys', ['1']], ['shelvesByKeys', ['2']], ['shelvesByKeys', ['5', 'x']]], $library->calls);
        self::assertSame([['1', '5'], ['2', 'x']], [self::keys($answer['a'] ?? null), self::keys($answer['b'] ?? null)]);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testNumberIsWrittenInOneWay(): void
    {
        $stage = new Stage(Stage::data());

        foreach (['01', '1 ', 'x', '+1', '1.0'] as $key) {
            $answer = $stage->portion(['name' => '$record', 'args' => ['type' => 'author', 'key' => $key], 'select' => new stdClass()]);
            self::assertSame(['full', null, []], [$answer->kind, $answer->root, $answer->topics]);
        }

        self::assertSame([], $stage->world->calls);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testSelectionTellsWhatIsAskedAnywhere(): void
    {
        $library = new Library([new Shelf('1', '2')], boxes: ['1' => ['b']]);
        self::read($library, [
            'a' => ['all', ['boxes' => ['select' => ['color' => true, 'shelves' => ['select' => ['note' => true]]]], 'shelves' => ['repeat' => 5]]],
            'b' => ['first', ['name' => true]],
            'c' => ['$record', [], ['type' => 'box', 'key' => 'b']],
        ]);

        self::assertSame(['name', 'note'], $library->seen('all'));
        self::assertSame(['name', 'note'], $library->seen('first'));
        self::assertSame(['name', 'note'], $library->seen('shelvesOfShelves'));
        self::assertSame(['color'], $library->seen('boxes'));
        self::assertSame(['color'], $library->seen('boxesByKeys'));

        self::read($library, ['a' => ['all', []], 'c' => ['$record', [], ['type' => 'box', 'key' => 'b']]]);
        self::assertSame([], $library->seen('all'));
        self::assertSame([], $library->seen('boxesByKeys'));
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testListsOfOneNameButDifferentOwners(): void
    {
        $library = new Library([new Shelf('b')], ['b' => ['2']], ['b' => ['b']]);
        $answer = self::read($library, ['a' => ['first', ['shelves' => ['select' => []], 'boxes' => ['select' => ['shelves' => ['select' => []]]]]]]);

        self::assertSame(['b', '2', 'b', 'in b'], self::keys($answer['a'] ?? null));
        self::assertContains(['shelvesOfShelves', ['b']], $library->calls);
        self::assertContains(['shelvesOfBoxes', ['b']], $library->calls);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testTopicsOfWhatWasUsed(): void
    {
        $topics = new Topics(Stage::SECRET);
        $library = new Library([new Shelf('1')]);
        $answer = self::read($library, ['empty list' => ['first', ['shelves' => ['select' => []]]], 'all' => ['all', []]]);

        self::assertSame($topics->hashes(['first', 'shelves of shelves']), ($answer['empty list'] ?? null)?->topics);
        self::assertSame($topics->hashes(['all', 'first']), ($answer['all'] ?? null)?->topics, 'the record was taken as the first read gave it');
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testNumbersAsTopicsStayTexts(): void
    {
        $context = new Context(null);
        $context->follow('5');
        $context->follow('a');
        $context->follow('5');

        self::assertSame(['5', 'a'], $context->topics());
        self::assertNull($context->user());
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testNothingIsAskedForAFailedPortion(): void
    {
        $library = new Library([new Shelf('1', '2')], broken: ['shelvesByKeys', 'shelvesOfShelves']);
        $select = ['next' => ['select' => []], 'shelves' => ['select' => []]];
        self::read($library, ['a' => ['first', $select]]);

        self::assertSame([['first', null], ['shelvesByKeys', ['2']]], $library->calls);

        $answer = self::read($library, ['a' => ['first', $select], 'b' => ['first', ['shelves' => ['select' => []]]]]);
        $errors = array_map(static fn(stdClass $portion): mixed => $portion->error instanceof stdClass ? $portion->error->detail : null, $answer);
        self::assertSame(['a' => 'shelvesByKeys is broken', 'b' => 'shelvesOfShelves is broken'], $errors, 'the first error stays');
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testRefusedPortionSpendsNoCalls(): void
    {
        $library = new Library([new Shelf('1'), new Shelf('2')]);
        $answer = self::read($library, [
            'a' => ['all', ['pages' => ['page' => ['size' => 2], 'select' => []]]],
            'b' => ['first', ['shelves' => ['select' => []]]],
        ], new Limits(records: 3, calls: 1));

        self::assertSame(['a' => 'error', 'b' => 'full'], array_map(static fn(stdClass $portion): mixed => $portion->kind, $answer));
        self::assertSame([['all', null], ['first', null], ['shelvesOfShelves', ['1']]], $library->calls);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testTreeAsksOnlyForWhatFits(): void
    {
        $library = new Library([new Shelf('1'), new Shelf('2'), new Shelf('3')]);
        self::read($library, ['a' => ['all', ['pages' => ['page' => ['size' => 2], 'repeat' => 9]]]], new Limits(records: 5));

        self::assertSame([['all', null], ['pages', ['1', '2']]], $library->calls);

        $library = new Library([new Shelf('1')]);
        self::read($library, ['a' => ['all', ['pages' => ['page' => ['size' => 2], 'repeat' => 9]]]], new Limits(records: 1));

        self::assertSame([['all', null]], $library->calls);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testNothingIsAskedTwice(): void
    {
        $library = new Library([new Shelf('1', '2'), new Shelf('2', '1')], ['1' => ['2']]);
        $answer = self::read($library, ['a' => ['first', [
            'shelves' => ['select' => []],
            'next' => ['select' => ['next' => ['select' => ['shelves' => ['select' => []]]]]],
        ]]]);

        self::assertSame(['1', '2'], self::keys($answer['a'] ?? null));
        self::assertSame(['first', 'shelvesByKeys', 'shelvesOfShelves'], array_column($library->calls, 0));
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testRecordsSpendCalls(): void
    {
        $record = static fn(string $key): array => ['$record', [], ['type' => 'shelf', 'key' => $key]];
        $answer = self::read(new Library([new Shelf('1'), new Shelf('2')]), ['a' => $record('1'), 'b' => $record('2'), 'c' => $record('1')], new Limits(calls: 1));

        self::assertSame(['a' => 'full', 'b' => 'error', 'c' => 'full'], array_map(static fn(stdClass $portion): mixed => $portion->kind, $answer));
        self::assertEquals((object) ['code' => 'too_heavy', 'detail' => 'The request needs more than 1 calls of the project: ask for fewer links.'], ($answer['b'] ?? null)?->error);

        $answer = self::read(new Library([], broken: ['shelvesByKeys']), ['a' => $record('1')]);
        self::assertEquals((object) ['code' => 'internal', 'detail' => 'shelvesByKeys is broken'], ($answer['a'] ?? null)?->error);
    }

    /**
     * @param list<string>        $expected
     * @param array<list<string>> $inside
     *
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideTreeCountsARecordOnceCases')]
    public function testTreeCountsARecordOnce(array $expected, array $inside, int $repeat): void
    {
        $library = new Library([new Shelf('1')], array_combine(array_map(strval(...), array_keys($inside)), $inside));
        $answer = self::read($library, ['a' => ['first', ['shelves' => ['repeat' => $repeat]]]]);

        self::assertSame($expected, self::keys($answer['a'] ?? null));
    }

    /** @return iterable<string, array{list<string>, array<list<string>>, int}> */
    public static function provideTreeCountsARecordOnceCases(): iterable
    {
        yield 'twice in one list' => [['1', '2'], ['1' => ['2', '2']], 1];

        yield 'known already' => [['1', '2', '3'], ['1' => ['2'], '2' => ['1', '3']], 2];

        yield 'one too many' => [['1', '2'], ['1' => ['2'], '2' => ['1', '3']], 1];
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testListMayBeAsLongAsTheLimit(): void
    {
        $library = new Library([new Shelf('1'), new Shelf('2')], ['1' => ['1', '2']]);
        $answer = self::read($library, ['a' => ['all', ['shelves' => ['select' => []]]]], new Limits(list: 2));

        self::assertSame('full', ($answer['a'] ?? null)?->kind);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testGoneKeyIsWhole(): void
    {
        $marks = new Memory();
        $reader = self::reader(new Library([new Shelf('1'), new Shelf('a:b:c')]), new Limits(), $marks);
        $first = self::ask($reader, ['a' => ['all', []]])['a'] ?? null;
        self::assertIsString($first?->mark);

        $reader = self::reader(new Library([new Shelf('1')]), new Limits(), $marks);
        $answer = self::ask($reader, ['a' => ['all', [], [], $first->mark]])['a'] ?? null;
        self::assertSame(['delta', [['shelf', 'a:b:c']]], [$answer?->kind, $answer?->gone]);
    }

    /**
     * @param array<string, array{0: string, 1: array<string, mixed>, 2?: array<string, mixed>, 3?: string}> $portions
     *
     * @return array<string, stdClass>
     *
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    private static function read(Library $library, array $portions, Limits $limits = new Limits()): array
    {
        return self::ask(self::reader($library, $limits, null), $portions);
    }

    /** @throws ReflectionException */
    private static function reader(Library $library, Limits $limits, ?Memory $marks): Reader
    {
        return new Reader(Compiler::compile([Library::class]), new Calls(new Services([$library]), new KeyedHydrator(new SimpleHydrator()), null, new NullLogger(), true), new Topics(Stage::SECRET), $limits, null, $marks);
    }

    /**
     * @param array<string, array{0: string, 1: array<string, mixed>, 2?: array<string, mixed>, 3?: string}> $portions
     *
     * @return array<string, stdClass>
     *
     * @throws JsonException
     * @throws Malformed
     */
    private static function ask(Reader $reader, array $portions): array
    {
        $reads = array_map(static fn(array $portion): array => ['name' => $portion[0], 'select' => $portion[1], 'args' => (object) ($portion[2] ?? []), 'mark' => $portion[3] ?? null], $portions);
        $request = json_decode(str_replace('"select":[]', '"select":{}', json_encode(['reads' => $reads], JSON_THROW_ON_ERROR)), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(stdClass::class, $request);
        $answers = json_decode(json_encode($reader->read($request, new Account('anna'))['reads'], JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(stdClass::class, $answers);

        return array_filter(Stage::fields($answers), static fn(mixed $answer): bool => $answer instanceof stdClass);
    }

    /** @return list<string> the keys of the records sent */
    private static function keys(?stdClass $portion): array
    {
        self::assertSame('full', $portion?->kind, var_export($portion, true));
        $keys = [];

        foreach (\is_array($portion->refs) ? $portion->refs : [] as $ref) {
            if ($ref instanceof stdClass && \is_string($ref->k)) {
                $keys[] = $ref->k;
            }
        }

        return $keys;
    }
}
