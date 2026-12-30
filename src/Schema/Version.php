<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * The field which holds the version of a record.
 *
 * @internal
 */
final readonly class Version
{
    public function __construct(public string $name, public FieldType $type) {}
}
