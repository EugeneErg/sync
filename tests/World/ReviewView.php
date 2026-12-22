<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;

#[Type('review')]
final readonly class ReviewView
{
    public function __construct(#[Key] public int $id, public string $text, public int $rating) {}
}
