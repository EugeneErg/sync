<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * A record of a portion: the fields asked for by all the paths which led to it.
 *
 * @internal
 */
final class Record
{
    /** @var array<string, mixed> */
    public array $values = [];

    /** @var array<string, string> */
    public array $hidden = [];

    public readonly string $id;

    public function __construct(public readonly string $type, public readonly string $key)
    {
        $this->id = self::id($type, $key);
    }

    public static function id(string $type, int|string $key): string
    {
        return "{$type}:{$key}";
    }
}
