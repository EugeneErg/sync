<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Reading\Calls;
use EugeneErg\Sync\Reading\ReadError;
use EugeneErg\Sync\Reading\Record;
use EugeneErg\Sync\Reading\Selection;
use EugeneErg\Sync\Reading\Values;
use EugeneErg\Sync\Schema\Schema;
use JsonException;
use LogicException;

/**
 * Notices that somebody else has changed a record since the user saw it.
 *
 * @internal
 */
final readonly class Versions
{
    public function __construct(private Schema $schema, private Calls $calls, private Limits $limits, private Journal $journal) {}

    /**
     * The versions of the records as they are now.
     *
     * @param array<class-string, list<string>> $keys
     *
     * @return array<string, null|string> JSON by the id of the record; null when there is no record to see
     *
     * @throws JsonException
     * @throws ReadError
     */
    public function now(array $keys, Account $account): array
    {
        $versions = [];

        foreach ($keys as $class => $some) {
            $type = $this->schema->type($class);
            $version = $type->version;

            if ($version === null) {
                continue;
            }

            foreach ($some as $key) {
                $versions[Record::id($type->name, $key)] = null;
            }

            foreach (array_chunk(array_unique($some), $this->limits->lookup) as $chunk) {
                $given = $this->calls->call(
                    $this->schema->lookup($class),
                    $account,
                    new Selection([$version->name => $version->type]),
                    false,
                    keys: $type->intKey ? array_map(intval(...), $chunk) : $chunk,
                );

                foreach (\is_array($given->result) ? $given->result : [] as $view) {
                    $fields = $view instanceof $class ? get_object_vars($view) : throw new LogicException("A record of {$class} is expected, " . get_debug_type($view) . ' given.');
                    $key = $fields[$type->key] ?? null;
                    $id = \is_int($key) || \is_string($key) ? Record::id($type->name, $key) : '';

                    if (!\array_key_exists($id, $versions)) {
                        throw new LogicException("The #[Lookup] of {$class} gave the record {$id}, which nobody asked for.");
                    }

                    $versions[$id] = Canonical::json(Values::of($version->type, $fields[$version->name] ?? null, "{$class}::\${$version->name}"));
                }
            }
        }

        return $versions;
    }

    /**
     * Whether the record has been changed by others since the user saw it. His own commands over it are not strangers:
     * they must make one chain from the version seen to the present one.
     *
     * @param string $id the record, by its real key
     */
    public function isStale(Seen $seen, string $id, ?string $now, string $account, string $client): bool
    {
        $at = $seen->version;
        $known = $at !== null;

        foreach ($seen->own as $seq) {
            $entry = $this->journal->find(new CommandId($account, $client, $seq));
            $versions = $entry === null ? null : Outcome::of($entry)->versions[$id] ?? null;

            if ($versions === null) {
                continue; // cancelled before it was sent, rejected, or is not about this record
            }

            [$before, $after] = $versions;

            if ($before !== $at) {
                return $known; // a stranger was between them; or the user has never seen a version, and there is nothing to compare
            }

            [$at, $known] = [$after, true];
        }

        return $known && $at !== $now;
    }
}
