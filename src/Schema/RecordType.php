<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * A class with #[Type] and #[Key], as the protocol sees it.
 *
 * @internal
 */
final readonly class RecordType
{
    /**
     * @param class-string             $class
     * @param array<string, FieldType> $fields
     * @param array<string, Link>      $links
     * @param list<string>             $hidden the names of the fields and links which some users do not see
     */
    public function __construct(
        public string $name,
        public string $class,
        public string $key,
        public bool $intKey,
        public ?Version $version,
        public array $fields,
        public array $links,
        public array $hidden = [],
    ) {}
}
