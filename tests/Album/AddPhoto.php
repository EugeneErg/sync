<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

use EugeneErg\Sync\Attributes\File;

final readonly class AddPhoto
{
    /**
     * @param string            $photo  what was taken
     * @param null|list<string> $others the same from the other sides
     */
    public function __construct(#[File] public string $photo, #[File] public ?array $others = null, #[File] public ?string $cover = null) {}
}
