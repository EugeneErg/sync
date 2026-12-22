<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class JoinBooks
{
    /** @param list<int> $ids */
    public function __construct(#[KeyOf(BookView::class)] public array $ids) {}
}
