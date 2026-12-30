<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * Data of the project which may look like a link and so is escaped.
 *
 * @internal
 */
final readonly class Raw
{
    public function __construct(public mixed $data) {}
}
