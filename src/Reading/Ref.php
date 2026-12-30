<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * A link to a record of the portion, before it gets its number.
 *
 * @internal
 */
final readonly class Ref
{
    public function __construct(public Record $record) {}
}
