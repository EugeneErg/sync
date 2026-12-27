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

    /**
     * Who asks, for a method that is closed to guests.
     *
     * @throws Denied when it is open to them, and this one is a guest
     */
    public function signedIn(): Account
    {
        return $this->account ?? throw new Denied('A guest has asked for what is only of those who have signed in.');
    }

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
