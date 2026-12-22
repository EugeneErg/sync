<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;

final readonly class SplitBook
{
    public function __construct(#[KeyOf(BookView::class)] public int $id, #[NewKey(BookView::class)] public string $first, #[NewKey(BookView::class)] public string $second) {}
}
