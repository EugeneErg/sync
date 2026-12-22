<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use Closure;

/** A part of a list, as the method of the project gives it. */
final readonly class Slice
{
    /**
     * @param list<object> $items
     * @param null|string  $end   the cursor of the last item
     * @param bool         $more  whether the bounds of the page hold more records
     */
    public function __construct(public array $items, public ?string $end = null, public bool $more = false) {}

    /**
     * The usual way: take $page->size + 1 records, the extra one only tells that there are more.
     *
     * @template T of object
     *
     * @param list<T>            $items
     * @param Closure(T): string $cursor
     */
    public static function of(array $items, Page $page, Closure $cursor): self
    {
        $taken = \array_slice($items, 0, $page->size);
        $last = $taken === [] ? null : $taken[\count($taken) - 1];

        return new self($taken, $last === null ? null : $cursor($last), \count($items) > $page->size);
    }
}
