<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/** Everything the front can see and the methods which give it. */
final readonly class Schema
{
    /**
     * @param array<class-string, RecordType>            $types    by class
     * @param array<string, ReadMethod>                  $reads    by name
     * @param array<class-string, Method>                $lookups  by the class of the records
     * @param array<class-string, array<string, Method>> $lists    by the class of the owner and the name of the link
     * @param array<string, CommandMethod>               $commands by name
     * @param string                                     $hash     changes with anything the client reads
     */
    public function __construct(
        public array $types,
        public array $reads,
        public array $lookups,
        public array $lists,
        public array $commands,
        public string $hash,
    ) {}

    /** @param class-string $class */
    public function type(string $class): RecordType
    {
        return $this->types[$class] ?? throw new InvalidSchema("{$class} is not a record of the schema.");
    }

    /** @param class-string $class */
    public function lookup(string $class): Method
    {
        return $this->lookups[$class] ?? throw new InvalidSchema("{$class} has no #[Lookup].");
    }

    /** @param class-string $class the class of the owner */
    public function list(string $class, string $name): Method
    {
        return $this->lists[$class][$name] ?? throw new InvalidSchema("{$class} has no #[ListOf] for '{$name}'.");
    }

    public function named(string $name): ?RecordType
    {
        foreach ($this->types as $type) {
            if ($type->name === $name) {
                return $type;
            }
        }

        return null;
    }
}
