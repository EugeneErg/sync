<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * A method of the project and what it takes.
 *
 * @internal
 */
final readonly class Method
{
    /**
     * @param class-string      $service
     * @param list<Parameter>   $parameters
     * @param null|class-string $arguments  the class of the object of arguments
     */
    public function __construct(
        public string $service,
        public string $name,
        public array $parameters,
        public ?string $arguments,
        public Result $result,
        public bool $deprecated = false,
        public Access $access = new Access(),
    ) {}
}
