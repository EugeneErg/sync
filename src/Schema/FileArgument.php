<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * An argument of a command which holds a file, or a list of files.
 *
 * @internal
 */
final readonly class FileArgument
{
    public function __construct(public string $name, public bool $isList = false) {}
}
