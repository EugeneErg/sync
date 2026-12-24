<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use EugeneErg\Sync\Attributes\Field;

final readonly class Size
{
    /** @param list<int> $sides */
    public function __construct(#[Field(list: 'int')] public array $sides, public ?float $weight) {}
}
