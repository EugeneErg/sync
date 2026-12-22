<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

/** How a command ended. A journal keeps both texts as they are and does not look inside. */
final readonly class Entry
{
    /**
     * @param string $hash    of what the command was, to notice another one under its number
     * @param string $content JSON
     */
    public function __construct(public string $hash, public string $content) {}
}
