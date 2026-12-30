<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use Closure;
use EugeneErg\Sync\Account;
use LogicException;

/** What a handler knows about its command and tells of what it has done. */
final class Context
{
    /** @var array<string, string> */
    private array $topics = [];

    /** @var array<string, string> */
    private array $created = [];

    /** @var list<Closure(): mixed> */
    private array $afterwards = [];
    private bool $told = false;

    /**
     * @internal
     *
     * @param list<string> $new the temporary ids the command creates
     */
    public function __construct(public readonly Account $account, private readonly CommandId $id, private readonly array $new) {}

    /** The object the project gave to Account. */
    public function user(): mixed
    {
        return $this->account->user;
    }

    /** Who follows the topic reads again. */
    public function changed(string $topic): void
    {
        $this->topics[$topic] = $topic;
        $this->told = true;
    }

    /** Says that nobody has to read again, so that a forgotten changed() can be told from this. */
    public function nothingChanged(): void
    {
        $this->told = true;
    }

    /** The record the client knows by a temporary id has got a real one. */
    public function created(string $tempId, int|string $realId): void
    {
        if (!\in_array($tempId, $this->new, true)) {
            throw new LogicException("created() was told of {$tempId}, which is not a #[NewKey] of this command.");
        }

        $this->created[$tempId] = (string) $realId;
    }

    /**
     * Does the work once the command is finished and cannot be undone. It is lost if the process dies at that moment.
     *
     * @param Closure(): mixed $work
     */
    public function afterwards(Closure $work): void
    {
        $this->afterwards[] = $work;
    }

    /** The same for every repeat of this command: give it to whom you call outside. */
    public function idempotencyKey(): string
    {
        return $this->id->key();
    }

    /** @return list<string> */
    public function topics(): array
    {
        return array_values($this->topics);
    }

    /**
     * @internal
     *
     * @return array<string, string> the real ids by the temporary ones
     */
    public function ids(): array
    {
        return $this->created;
    }

    /**
     * @internal
     *
     * @return list<Closure(): mixed>
     */
    public function works(): array
    {
        return $this->afterwards;
    }

    /** @internal */
    public function isTold(): bool
    {
        return $this->told;
    }
}
