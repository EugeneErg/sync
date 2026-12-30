<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * A read the front may begin with.
 *
 * @internal
 */
final readonly class ReadMethod
{
    /** @param class-string $class the class of the records */
    public function __construct(
        public string $name,
        public string $class,
        public Method $method,
        public ?string $key = null,
    ) {}
}
