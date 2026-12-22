<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;

#[Type('author')]
final readonly class AuthorView
{
    public function __construct(#[Key] public int $id, public string $name, #[One(BookView::class)] public ?int $best) {}
}
