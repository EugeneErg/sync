<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

/**
 * What version of a record the user looked at when he gave the command.
 *
 * @internal
 */
final readonly class Seen
{
    /**
     * @param null|string $version JSON; null when the client has not seen any
     * @param array<int>  $own     the earlier commands of the client over the record, which that version does not hold yet
     */
    public function __construct(public string $type, public string $key, public ?string $version, public array $own) {}
}
