<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;

final readonly class CreateBook
{
    public function __construct(#[NewKey(BookView::class)] public string $id, public string $title, #[KeyOf(AuthorView::class, reference: true)] public ?int $author = null) {}
}
