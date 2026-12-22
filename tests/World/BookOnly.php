<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class BookOnly
{
    public function __construct(#[KeyOf(BookView::class)] public int $id) {}
}
