<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

final readonly class ReviewFilter
{
    public function __construct(public ?int $rating = null) {}
}
