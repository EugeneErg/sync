<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

/** Tells the clients that something has changed, without telling what: they read it themselves. A lost signal is harmless. */
interface SignalSender
{
    /** @param non-empty-list<string> $topics the hashes of the topics, as the clients know them */
    public function send(array $topics): void;
}
