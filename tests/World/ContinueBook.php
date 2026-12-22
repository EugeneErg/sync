<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class ContinueBook
{
    public function __construct(#[KeyOf(BookView::class)] public int $id, #[KeyOf(BookView::class, reference: true)] public int $after) {}
}
