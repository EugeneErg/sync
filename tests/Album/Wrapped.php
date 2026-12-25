<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

final readonly class Wrapped
{
    public function __construct(public AddPhoto $inside) {}
}
