<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Commands\Context;
use EugeneErg\Sync\Contracts\Files;
use Override;

/** Keeps the photos: the command gets the files by the names of the album. */
final class Album implements Files
{
    /** @var array<string, string> by the owner and the name of the client */
    public array $files = [];

    /** @var list<AddPhoto> */
    public array $added = [];

    #[Command('addPhoto')]
    public function add(AddPhoto $photo, Context $context): void
    {
        $this->added[] = $photo;
        $context->nothingChanged();
    }

    #[Override]
    public function find(string $account, string $name): ?string
    {
        return $this->files["{$account} {$name}"] ?? null;
    }
}
