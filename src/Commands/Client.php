<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Malformed;
use stdClass;

/**
 * The random name a client has given to itself.
 *
 * @internal
 */
final class Client
{
    /** @throws Malformed */
    public static function of(stdClass $request): string
    {
        $client = $request->client ?? null;

        return \is_string($client) && preg_match('/^[\w-]{22,64}$/D', $client) === 1
            ? $client
            : throw new Malformed('client must be 22 to 64 letters, digits, _ and -: 128 random bits made once.');
    }
}
