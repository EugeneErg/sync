<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class MoveReview
{
    public function __construct(#[KeyOf(ReviewView::class)] public int $id, #[KeyOf(BookView::class)] public int $to) {}
}
