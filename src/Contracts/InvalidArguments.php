<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use RuntimeException;

final class InvalidArguments extends RuntimeException
{
    /** @param list<Violation> $violations */
    public function __construct(public readonly array $violations)
    {
        parent::__construct(implode('; ', array_map(
            static fn(Violation $violation): string => $violation->pointer . ': ' . $violation->detail,
            $violations,
        )));
    }
}
