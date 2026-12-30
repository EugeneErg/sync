<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Schema\RecordType;

/**
 * A link of an opened record which waits for its records.
 *
 * @internal
 */
final readonly class Wanted
{
    /** @param int|string $key the key of the record behind the link, or of the owner of the list */
    public function __construct(
        public Portion $portion,
        public RecordType $owner,
        public Record $record,
        public string $name,
        public LinkChoice $link,
        public int|string $key,
    ) {}
}
