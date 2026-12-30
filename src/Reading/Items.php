<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * A page of a link.
 *
 * @internal
 */
final readonly class Items
{
    /** @param list<Ref> $items */
    public function __construct(public array $items, public ?string $end, public bool $more) {}
}
