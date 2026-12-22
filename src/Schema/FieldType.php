<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/** The type of a value in the protocol. */
final readonly class FieldType
{
    /**
     * @param null|self           $element the type of the elements of a list
     * @param array<string, self> $fields  the fields of an object
     */
    public function __construct(
        public ValueKind $kind,
        public bool $nullable = false,
        public ?self $element = null,
        public array $fields = [],
    ) {}
}
