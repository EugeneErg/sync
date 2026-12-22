<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use Closure;
use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\TempId;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\UnitOfWork;
use Override;
use Throwable;

/** Keeps the promises about the data of the world, the journal included. */
final class Office implements Journal, UnitOfWork
{
    /** @var null|Closure(): mixed what others do while the next work goes on */
    public ?Closure $meanwhile = null;

    /** @var array<string, array<string, array<int, Entry>>> by the account, the client and the number */
    private array $entries = [];

    /** @var array<string, TempId> */
    private array $pairs = [];

    public function __construct(private readonly Data $data) {}

    #[Override]
    public function snapshot(Closure $work): mixed
    {
        return $work();
    }

    #[Override]
    public function atomic(Closure $work): mixed
    {
        if ($this->meanwhile !== null) {
            [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
            $state = [$this->data->copy(), $this->entries, $this->pairs];
            $work();
            $this->restore($state);
            $meanwhile();
        }

        return $this->attempt($work);
    }

    #[Override]
    public function attempt(Closure $work): mixed
    {
        $state = [$this->data->copy(), $this->entries, $this->pairs];

        try {
            return $work();
        } catch (Throwable $exception) {
            $this->restore($state);

            throw $exception;
        }
    }

    #[Override]
    public function begin(CommandId $id): ?Entry
    {
        return $this->find($id);
    }

    #[Override]
    public function finish(CommandId $id, Entry $entry): void
    {
        $this->entries[$id->account][$id->client][$id->seq] = $entry;
    }

    #[Override]
    public function find(CommandId $id): ?Entry
    {
        return $this->entries[$id->account][$id->client][$id->seq] ?? null;
    }

    #[Override]
    public function finished(string $account, string $client, int $since, array $waiting): iterable
    {
        foreach ($this->entries[$account][$client] ?? [] as $seq => $entry) {
            if ($seq > $since || \in_array($seq, $waiting, true)) {
                yield $seq => $entry;
            }
        }
    }

    #[Override]
    public function tempId(string $account, string $client, string $tempId): ?TempId
    {
        return $this->pairs["{$client}:{$tempId}:{$account}"] ?? null;
    }

    #[Override]
    public function remember(string $account, string $client, TempId $pair): void
    {
        $this->pairs["{$client}:{$pair->tempId}:{$account}"] = $pair;
    }

    /** @param array{array<string, array<int|string, array<string, mixed>>>, array<string, array<string, array<int, Entry>>>, array<string, TempId>} $state */
    private function restore(array $state): void
    {
        $this->data->restore($state[0]);
        [, $this->entries, $this->pairs] = $state;
    }
}
