<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;

final readonly class CreateReview
{
    public function __construct(#[NewKey(ReviewView::class)] public string $id, #[KeyOf(BookView::class, reference: true)] public int $book, public string $text) {}
}
