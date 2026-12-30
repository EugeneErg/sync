<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * What a command does to the record behind a key.
 *
 * @internal
 */
enum KeyRole
{
    /** Creates it; the client has given it a temporary id. */
    case Named;

    /** Creates it with the key the client has made. */
    case Created;

    case Changed;

    /** Only points at it. */
    case Mentioned;

    public function creates(): bool
    {
        return $this === self::Named || $this === self::Created;
    }
}
