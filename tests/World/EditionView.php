<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;

#[Type('edition')]
final readonly class EditionView
{
    public function __construct(#[Key] public string $id, public int $year) {}
}
