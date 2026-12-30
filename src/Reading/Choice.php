<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Schema\FieldType;

/**
 * What the front asks of a record: its fields and its links. A link with repeat leads back to this very object.
 *
 * @internal
 */
final class Choice
{
    /**
     * @param class-string              $class
     * @param array<string, FieldType>  $fields
     * @param array<string, LinkChoice> $links  by the name in the answer
     */
    public function __construct(
        public readonly string $class,
        public array $fields = [],
        public array $links = [],
    ) {}
}
