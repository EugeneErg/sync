<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;

final readonly class CreateEdition
{
    public function __construct(#[NewKey(EditionView::class, fromClient: true)] public string $id, #[KeyOf(BookView::class, reference: true)] public int $book, public int $year) {}
}
