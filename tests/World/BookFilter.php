<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

final readonly class BookFilter
{
    public function __construct(public ?string $genre = null) {}
}
