<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * A method which does a command.
 *
 * @internal
 */
final readonly class CommandMethod
{
    /**
     * @param class-string          $service
     * @param list<bool>            $parameters what the method takes, in its order: true for the arguments, false for the context
     * @param null|class-string     $arguments
     * @param list<KeyArgument>     $keys
     * @param null|FieldType        $result     null when it returns nothing
     * @param array<string, string> $rejects    the meanings of the reasons by code
     * @param list<FileArgument>    $files
     */
    public function __construct(
        public string $name,
        public string $service,
        public string $method,
        public array $parameters,
        public ?string $arguments,
        public array $keys,
        public ?FieldType $result,
        public bool $anyVersion,
        public bool $replaceable = false,
        public array $rejects = [],
        public bool $deprecated = false,
        public array $files = [],
        public Access $access = new Access(),
    ) {}
}
