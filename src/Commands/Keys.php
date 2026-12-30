<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Reading\Record;
use EugeneErg\Sync\Schema\CommandMethod;
use EugeneErg\Sync\Schema\KeyRole;
use EugeneErg\Sync\Schema\Schema;

/**
 * The keys of the records a command deals with: finds the real ids behind the temporary ones and tells which commands are linked.
 *
 * @internal
 */
final readonly class Keys
{
    public function __construct(private Schema $schema, private Journal $journal) {}

    /**
     * The arguments with the real ids.
     *
     * @return array<string, mixed>
     *
     * @throws Failed   when the command which creates the record has not come yet
     * @throws Rejected when the record will never be created
     */
    public function real(CommandMethod $method, Asked $asked, string $account, string $client): array
    {
        $arguments = $asked->arguments;

        foreach ($method->keys as $key) {
            $given = $arguments[$key->name] ?? null;

            if ($key->role === KeyRole::Named) {
                if (!TempId::is($given) || $this->journal->tempId($account, $client, $given) !== null) {
                    throw new Rejected('invalid_args', "/{$key->name}: It must be a new temporary id.", [new Violation("/{$key->name}", 'temp_id', 'It must be a new temporary id.')]);
                }

                continue;
            }

            $type = $this->schema->type($key->class)->name;
            $real = fn(mixed $one): mixed => TempId::is($one) ? $this->one($type, $one, $account, $client, "/{$key->name}") : $one;

            if ($given !== null) {
                $arguments[$key->name] = \is_array($given) ? array_map($real, $given) : $real($given);
            }
        }

        return $arguments;
    }

    /** The real key of a record; the same key when nothing better is known. */
    public function known(string $key, string $account, string $client): string
    {
        return TempId::is($key) ? $this->journal->tempId($account, $client, $key)->realId ?? $key : $key;
    }

    /**
     * What the command deals with, by the roles: a command without keys deals with its own name.
     *
     * @return array<string, KeyRole>
     */
    public function touched(Asked $asked, string $account, string $client): array
    {
        $touched = [];

        foreach ($this->schema->commands[$asked->name]->keys ?? [] as $key) {
            $given = $asked->arguments[$key->name] ?? null;

            foreach (\is_array($given) ? $given : [$given] as $one) {
                if (\is_string($one)) {
                    $id = Record::id($this->schema->type($key->class)->name, $this->known($one, $account, $client));
                    $touched[$id] = ($touched[$id] ?? KeyRole::Mentioned) === KeyRole::Mentioned ? $key->role : $touched[$id];
                }
            }
        }

        return $touched === [] ? [$asked->name => KeyRole::Changed] : $touched;
    }

    /**
     * Whether the later command must wait for the earlier one. Two commands which only mention a record do not
     * depend on each other, and one which mentions it waits only for its creation.
     *
     * @param array<string, KeyRole> $earlier
     * @param array<string, KeyRole> $later
     */
    public static function linked(array $earlier, array $later): bool
    {
        foreach ($later as $id => $role) {
            $before = $earlier[$id] ?? null;

            if ($before?->creates() === true || ($before === KeyRole::Changed && $role !== KeyRole::Mentioned)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws Failed
     * @throws Rejected
     */
    private function one(string $type, string $tempId, string $account, string $client, string $pointer): string
    {
        $pair = $this->journal->tempId($account, $client, $tempId);

        if ($pair === null) {
            throw new Failed('unresolved_id', "Nothing is known of {$tempId} yet: send the command which creates it first.");
        }

        if ($pair->type !== $type) {
            throw new Rejected('invalid_args', "{$pointer}: It must be the key of '{$type}'.", [new Violation($pointer, 'type', "It must be the key of '{$type}'.")]);
        }

        return $pair->realId ?? throw new Rejected('dependency_failed', "The creation of {$tempId} was rejected.");
    }
}
