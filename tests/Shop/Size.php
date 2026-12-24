<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use EugeneErg\Sync\Attributes\Field;

/** How big it is. */
final readonly class Size
{
    /** @param list<int> $sides in millimetres */
    public function __construct(#[Field(list: 'int')] public array $sides, public ?float $weight) {}
}
