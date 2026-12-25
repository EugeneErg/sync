<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

final readonly class Mirror
{
    public function __construct(public ?Deep $deep = null) {}
}
