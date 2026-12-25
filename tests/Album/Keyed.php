<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

use EugeneErg\Sync\Attributes\File;
use EugeneErg\Sync\Attributes\KeyOf;

final readonly class Keyed
{
    public function __construct(#[File, KeyOf(PhotoView::class)] public string $photo) {}
}
