<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * A field behind which other records stand.
 *
 * @internal
 */
final readonly class Link
{
    /**
     * @param class-string $target the class of the records behind the link
     * @param bool         $many   a list of the owner, not one record
     */
    public function __construct(
        public string $name,
        public string $target,
        public bool $many = false,
        public bool $paged = false,
    ) {}
}
