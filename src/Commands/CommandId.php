<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

/** A command is known by who sent it, from which client and under what number. */
final readonly class CommandId
{
    public function __construct(public string $account, public string $client, public int $seq) {}

    /** The same for every repeat of the command: a payment system asks for such a key. */
    public function key(): string
    {
        return hash('sha256', "{$this->client}:{$this->seq}:{$this->account}");
    }
}
