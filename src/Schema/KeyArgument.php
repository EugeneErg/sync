<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/** An argument of a command which holds the key of a record, or a list of keys. */
final readonly class KeyArgument
{
    /** @param class-string $class */
    public function __construct(public string $name, public string $class, public KeyRole $role) {}
}
