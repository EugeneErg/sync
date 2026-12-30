<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Schema\Link;

/**
 * A link the front asks for.
 *
 * @internal
 */
final readonly class LinkChoice
{
    /**
     * @param array<string, mixed> $arguments
     * @param null|Page            $page      null for one record and for a list without pages
     * @param null|int             $repeat    how many records of a tree to give at most
     * @param string               $question  the same for the links one call can answer
     */
    public function __construct(
        public Link $link,
        public array $arguments,
        public ?Page $page,
        public Choice $choice,
        public ?int $repeat,
        public string $question,
    ) {}
}
