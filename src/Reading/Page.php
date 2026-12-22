<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/** What part of a list to give: up to $size records after the cursor $after and not beyond the cursor $until. */
final readonly class Page
{
    public function __construct(public int $size, public ?string $after = null, public ?string $until = null) {}
}
