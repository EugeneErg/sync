<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * An argument of a command which holds the key of a record, or a list of keys.
 *
 * @internal
 */
final readonly class KeyArgument
{
    /**
     * @param class-string $class
     * @param bool         $isInt whether it is an integer in PHP; over the network a key is always a string
     */
    public function __construct(public string $name, public string $class, public KeyRole $role, public bool $isInt = false, public bool $isList = false) {}
}
