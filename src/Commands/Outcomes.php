<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Malformed;
use stdClass;

/**
 * Which outcomes of its commands a client asks for when it reads.
 *
 * @internal
 */
final readonly class Outcomes
{
    /** @param array<int> $waiting */
    private function __construct(private string $account, private string $client, private int $since, private array $waiting) {}

    /**
     * Null when nobody can have sent any.
     *
     * @throws Malformed
     */
    public static function asked(stdClass $request, ?Account $account): ?self
    {
        if ($account === null || !isset($request->client)) {
            return null;
        }

        $since = $request->since ?? 0;
        $waiting = $request->waiting ?? [];

        if (!\is_int($since) || $since < 0 || !\is_array($waiting) || array_filter($waiting, is_int(...)) !== $waiting) {
            throw new Malformed('since must be the number of a command and waiting a list of such numbers.');
        }

        return new self($account->id, Client::of($request), $since, $waiting);
    }

    /** @return list<array<string, mixed>> */
    public function from(Journal $journal): array
    {
        $outcomes = [];

        foreach ($journal->finished($this->account, $this->client, $this->since, $this->waiting) as $seq => $entry) {
            $outcomes[$seq] = Outcome::of($entry)->numbered($seq);
        }

        ksort($outcomes);

        return array_values($outcomes);
    }
}
