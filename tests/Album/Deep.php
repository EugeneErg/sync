<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

final readonly class Deep
{
    public function __construct(public ?Looped $looped = null) {}
}
