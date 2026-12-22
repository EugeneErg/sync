<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Contracts\Violation;
use RuntimeException;

/** The command is understood and refused for good: the client takes its effect back and does not repeat it. */
final class Rejected extends RuntimeException
{
    /**
     * @param string          $reason     a short code for the front
     * @param list<Violation> $violations
     */
    public function __construct(public readonly string $reason, string $detail, public readonly array $violations = [])
    {
        parent::__construct($detail);
    }
}
