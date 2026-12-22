<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Account;

/** What a method of reading knows about the request. */
final class Context
{
    /** @var array<string, string> */
    private array $topics = [];

    public function __construct(public readonly ?Account $account) {}

    /** The object the project gave to Account, null for a guest. */
    public function user(): mixed
    {
        return $this->account?->user;
    }

    /** The answer must be read again when this topic changes. */
    public function follow(string $topic): void
    {
        $this->topics[$topic] = $topic;
    }

    /** @return list<string> */
    public function topics(): array
    {
        return array_values($this->topics);
    }
}
