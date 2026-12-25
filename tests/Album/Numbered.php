<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

use EugeneErg\Sync\Attributes\File;

final readonly class Numbered
{
    public function __construct(#[File] public int $photo) {}
}
