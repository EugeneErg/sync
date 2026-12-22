<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use RuntimeException;
use Throwable;

/** The whole request is refused, RFC 9457. */
final class Problem extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $problem, string $detail, ?Throwable $previous = null)
    {
        parent::__construct($detail, previous: $previous);
    }
}
