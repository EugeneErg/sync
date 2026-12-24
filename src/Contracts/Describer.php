<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use EugeneErg\SyncSchema\JsonSchema;

/** Tells the front what arguments the hydrator of the project takes. */
interface Describer
{
    /**
     * An object with "properties". The keys of records may be told as they are in PHP: the library makes strings of them.
     *
     * @param class-string $class
     */
    public function describe(string $class): JsonSchema;
}
