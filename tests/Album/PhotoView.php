<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;

#[Type('photo')]
final readonly class PhotoView
{
    public function __construct(#[Key] public int $id, public string $title) {}
}
