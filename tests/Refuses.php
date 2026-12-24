<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\Violation;
use Override;

final readonly class Refuses implements Hydrator
{
    /** @param list<Violation> $violations */
    public function __construct(private array $violations) {}

    /** @throws InvalidArguments */
    #[Override]
    public function hydrate(string $class, array $data): never
    {
        throw new InvalidArguments($this->violations);
    }
}
