<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Contracts\Violation;
use RuntimeException;

/** What the answer says instead of one portion; the other portions are not touched. */
final class ReadError extends RuntimeException
{
    /** @param list<Violation> $violations */
    public function __construct(public readonly ErrorCode $error, string $detail, public readonly array $violations = [])
    {
        parent::__construct($detail);
    }
}
