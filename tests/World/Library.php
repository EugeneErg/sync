<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Reading\Context;
use EugeneErg\Sync\Reading\Page;
use EugeneErg\Sync\Reading\Selection;
use EugeneErg\Sync\Reading\Slice;
use RuntimeException;

/** Gives what it holds and writes down what it was asked. */
final class Library
{
    /** @var list<array{string, mixed}> the names of the calls and the keys */
    public array $calls = [];

    /** @var array<string, list<string>> the fields every call saw as asked for */
    private array $selections = [];

    /** @var array<string, Shelf> */
    private array $shelves = [];

    /**
     * @param list<Shelf>         $shelves
     * @param array<list<string>> $inside  the keys of the shelves by the key of the owner
     * @param array<list<string>> $boxes   the keys of the boxes by the key of the shelf
     * @param list<string>        $broken  the calls which fail
     */
    public function __construct(array $shelves, private readonly array $inside = [], private readonly array $boxes = [], private readonly array $broken = [])
    {
        foreach ($shelves as $shelf) {
            $this->shelves["#{$shelf->id}"] = $shelf;
        }
    }

    /**
     * @return iterable<Shelf>
     *
     * @throws RuntimeException
     */
    #[Read('all', Shelf::class)]
    public function all(Selection $fields, Context $context): iterable
    {
        $this->called('all', null, $fields);
        $context->follow('all');

        foreach ($this->shelves as $shelf) {
            yield 'shelf' => $shelf;
        }
    }

    /** @throws RuntimeException */
    #[Read('first', Shelf::class)]
    public function first(Selection $fields, Context $context): ?Shelf
    {
        $this->called('first', null, $fields);
        $context->follow('first');

        return array_values($this->shelves)[0] ?? null;
    }

    /**
     * @param list<string> $keys
     *
     * @return iterable<Shelf>
     *
     * @throws RuntimeException
     */
    #[Lookup(Shelf::class)]
    public function shelvesByKeys(array $keys, Selection $fields, Context $context): iterable
    {
        $this->called('shelvesByKeys', $keys, $fields);
        $context->follow('shelves found');

        foreach ($keys as $key) {
            if (isset($this->shelves["#{$key}"])) {
                yield 'shelf' => $this->shelves["#{$key}"];
            }
        }
    }

    /**
     * @param list<string> $keys
     *
     * @return list<Box>
     *
     * @throws RuntimeException
     */
    #[Lookup(Box::class)]
    public function boxesByKeys(array $keys, Selection $fields): array
    {
        $this->called('boxesByKeys', $keys, $fields);

        return array_map(static fn(string $key): Box => new Box($key), $keys);
    }

    /**
     * @param list<string> $keys
     *
     * @return iterable<string, list<Shelf>>
     *
     * @throws RuntimeException
     */
    #[ListOf(Shelf::class, 'shelves')]
    public function shelvesOfShelves(array $keys, Selection $fields, Context $context): iterable
    {
        $this->called('shelvesOfShelves', $keys, $fields);
        $context->follow('shelves of shelves');

        foreach ($keys as $key) {
            yield $key => $this->inside($key);
        }
    }

    /**
     * @param list<string> $keys
     *
     * @return array<Slice>
     *
     * @throws RuntimeException
     */
    #[ListOf(Shelf::class, 'pages')]
    public function pages(array $keys, Selection $fields, Page $page): array
    {
        $this->called('pages', $keys, $fields);

        return array_combine($keys, array_map(fn(string $key): Slice => Slice::of($this->inside($key), $page, static fn(Shelf $shelf): string => $shelf->id), $keys));
    }

    /**
     * @param list<string> $keys
     *
     * @return array<list<Box>>
     *
     * @throws RuntimeException
     */
    #[ListOf(Shelf::class, 'boxes')]
    public function boxes(array $keys, Selection $fields): array
    {
        $this->called('boxes', $keys, $fields);

        return array_combine($keys, array_map(fn(string $key): array => array_map(static fn(string $box): Box => new Box($box), $this->boxes[$key] ?? []), $keys));
    }

    /**
     * @param list<string> $keys
     *
     * @return array<list<Shelf>>
     *
     * @throws RuntimeException
     */
    #[ListOf(Box::class, 'shelves')]
    public function shelvesOfBoxes(array $keys, Selection $fields): array
    {
        $this->called('shelvesOfBoxes', $keys, $fields);

        return array_combine($keys, array_map(static fn(string $key): array => [new Shelf("in {$key}")], $keys));
    }

    /** @return null|list<string> the fields the last call of this name saw as asked for */
    public function seen(string $name): ?array
    {
        return $this->selections[$name] ?? null;
    }

    /** @return list<Shelf> */
    private function inside(string $key): array
    {
        return array_map(fn(string $inside): Shelf => $this->shelves["#{$inside}"] ?? new Shelf($inside), $this->inside[$key] ?? []);
    }

    /** @throws RuntimeException */
    private function called(string $name, mixed $keys, Selection $fields): void
    {
        $this->calls[] = [$name, $keys];
        $this->selections[$name] = array_values(array_filter(['name', 'note', 'color'], $fields->has(...)));

        if (\in_array($name, $this->broken, true)) {
            throw new RuntimeException("{$name} is broken");
        }
    }
}
