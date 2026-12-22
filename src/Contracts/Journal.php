<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\TempId;

/** Remembers which commands are finished, and how; is always asked inside a work of the UnitOfWork, except find() and tempId(). */
interface Journal
{
    /**
     * Takes a command to work; null when it is met for the first time. The same command which comes at the same
     * moment waits here until the first one ends, and gets its entry, or null when the first one has left no trace.
     */
    public function begin(CommandId $id): ?Entry;

    public function finish(CommandId $id, Entry $entry): void;

    /** The entry of a finished command. */
    public function find(CommandId $id): ?Entry;

    /**
     * The finished commands of the client: with a number greater than $since or among $waiting.
     *
     * @param array<int> $waiting
     *
     * @return iterable<int, Entry> by the numbers of the commands
     */
    public function finished(string $account, string $client, int $since, array $waiting): iterable;

    /** What became of the record created under a temporary id; null when nothing is known of it. */
    public function tempId(string $account, string $client, string $tempId): ?TempId;

    public function remember(string $account, string $client, TempId $pair): void;
}
