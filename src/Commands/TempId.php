<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

/** The id a client gave to a record before the server created it. */
final readonly class TempId
{
    /** @param null|string $realId null when the creation was rejected */
    public function __construct(public string $type, public string $tempId, public ?string $realId) {}

    /** @phpstan-assert-if-true =string $key */
    public static function is(mixed $key): bool
    {
        return \is_string($key) && str_starts_with($key, 'tmp_');
    }
}
