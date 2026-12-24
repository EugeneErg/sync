<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;

#[Type('note')]
final readonly class NoteView
{
    public function __construct(#[Key] public int $id, public bool $isRead) {}
}
