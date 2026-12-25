<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

use EugeneErg\Sync\Attributes\File;
use EugeneErg\Sync\Attributes\NewKey;

final readonly class Named
{
    public function __construct(#[File, NewKey(PhotoView::class)] public string $photo) {}
}
