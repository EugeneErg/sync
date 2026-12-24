<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\KeyedHydrator;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Tests\World\BookView;
use EugeneErg\Sync\Tests\World\EditionView;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class KeyedHydratorTest extends TestCase
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    #[DataProvider('provideKeysAreGivenAsTheyAreInPhpCases')]
    public function testKeysAreGivenAsTheyAreInPhp(Keyed $expected, array $data): void
    {
        self::assertEquals($expected, (new KeyedHydrator(new SimpleHydrator()))->hydrate(Keyed::class, $data));
    }

    /** @return iterable<string, array{Keyed, array<string, mixed>}> */
    public static function provideKeysAreGivenAsTheyAreInPhpCases(): iterable
    {
        yield 'all' => [new Keyed(7, [5, -6], '8', ['5', 'a'], 'tmp', '9'), ['book' => '7', 'books' => ['5', '-6'], 'edition' => '8', 'editions' => ['5', 'a'], 'new' => 'tmp', 'text' => '9']];

        yield 'nothing' => [new Keyed(), []];

        yield 'nulls and an empty list' => [new Keyed(null, []), ['book' => null, 'books' => []]];

        yield 'zero' => [new Keyed(0), ['book' => '0']];
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $violations
     *
     * @throws ReflectionException
     */
    #[DataProvider('provideWrongKeysAreToldCases')]
    public function testWrongKeysAreTold(array $data, array $violations): void
    {
        try {
            (new KeyedHydrator(new SimpleHydrator()))->hydrate(Keyed::class, $data);
        } catch (InvalidArguments $exception) {
            self::assertTrue(array_is_list($exception->violations));
            self::assertSame($violations, array_column(array_map(static fn(Violation $violation): array => ["{$violation->pointer} {$violation->code}", $violation->detail], $exception->violations), 1, 0));

            return;
        }

        self::fail('It was taken.');
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, string>}> */
    public static function provideWrongKeysAreToldCases(): iterable
    {
        [$int, $string] = ['It must be of type int.', 'It must be of type string.'];

        yield 'a number is no text' => [['book' => 5], ['/book type' => $int]];

        yield 'it is written in one way only' => [['book' => '05'], ['/book type' => $int]];

        yield 'one of them' => [['books' => ['5', 5, '05', '6']], ['/books/1 type' => $int, '/books/2 type' => $int]];

        yield 'one of texts' => [['editions' => ['a', 5.5, 6]], ['/editions/1 type' => $string, '/editions/2 type' => $string]];

        yield 'a text' => [['edition' => 5], ['/edition type' => $string]];

        yield 'no list' => [['books' => '5'], ['/books type' => 'It must be of type array.']];

        yield 'a list' => [['book' => ['5']], ['/book type' => $int]];

        yield 'all at once' => [['book' => 'x', 'text' => 1, 'more' => 2, 'edition' => 3], [
            '/book type' => $int, '/edition type' => $string, '/text type' => $string, '/more unknown' => 'There is no such argument.',
        ]];
    }

    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    public function testClassesMayHoldOneAnother(): void
    {
        self::assertEquals(new Hen(new Egg(new Hen())), (new KeyedHydrator(new SimpleHydrator()))->hydrate(Hen::class, ['egg' => (object) ['hen' => (object) []]]));
    }

    /** @throws ReflectionException */
    public function testAWrongKeyIsToldOnce(): void
    {
        $told = new Violation('/book/x', 'positive', 'It must be positive.');
        $other = new Violation('/books', 'count', 'There must be more.');
        $hydrator = new KeyedHydrator(new Refuses([$told, $other, new Violation('', 'any', 'It is wrong.')]));

        try {
            $hydrator->hydrate(Keyed::class, ['book' => 'x']);
            self::fail('It was taken.');
        } catch (InvalidArguments $exception) {
            self::assertEquals([new Violation('/book', 'type', 'It must be of type int.'), $other, new Violation('', 'any', 'It is wrong.')], $exception->violations);
        }
    }
}

final readonly class Keyed
{
    /**
     * @param null|list<int>    $books
     * @param null|list<string> $editions
     */
    public function __construct(
        #[KeyOf(BookView::class)]
        public ?int $book = null,
        #[KeyOf(BookView::class)]
        public ?array $books = null,
        #[KeyOf(EditionView::class)]
        public ?string $edition = null,
        #[KeyOf(EditionView::class)]
        public ?array $editions = null,
        #[NewKey(BookView::class)]
        public string $new = '',
        public string $text = '',
    ) {}
}

final readonly class Hen
{
    public function __construct(public ?Egg $egg = null) {}
}

final readonly class Egg
{
    public function __construct(public ?Hen $hen = null, public ?self $inside = null, public ?Shell $shell = null) {}
}

final readonly class Shell
{
    public function __construct(public ?Hen $hen = null, public ?Egg $egg = null) {}
}
