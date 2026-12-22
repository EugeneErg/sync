<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\Type;

#[Type('box')]
#[Many('shelves', Shelf::class)]
final readonly class Box
{
    public function __construct(#[Key] public string $id, public string $color = '') {}
}
