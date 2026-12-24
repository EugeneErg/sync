<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Contracts\Describer;
use EugeneErg\SyncSchema\JsonSchema;
use LogicException;
use Override;

final readonly class Told implements Describer
{
    /** @param array<class-string, JsonSchema> $schemas */
    public function __construct(private array $schemas) {}

    #[Override]
    public function describe(string $class): JsonSchema
    {
        return $this->schemas[$class] ?? throw new LogicException("Nothing is told of {$class}.");
    }
}
