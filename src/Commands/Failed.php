<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use RuntimeException;

/**
 * The command could not be done now; it leaves no trace and the client repeats it.
 *
 * @internal
 */
final class Failed extends RuntimeException
{
    public function __construct(public readonly string $reason, string $detail)
    {
        parent::__construct($detail);
    }
}
