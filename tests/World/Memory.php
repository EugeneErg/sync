<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Reading\Fingerprint;
use Override;

/** Marks kept while the process lives. */
final class Memory implements Marks
{
    /** @var array<string, Fingerprint> */
    public array $kept = [];

    /** @var list<array{string, int}> */
    public array $saved = [];

    #[Override]
    public function find(string $mark): ?Fingerprint
    {
        return $this->kept[$mark] ?? null;
    }

    #[Override]
    public function save(string $mark, Fingerprint $fingerprint, int $seconds): void
    {
        $this->kept[$mark] = $fingerprint;
        $this->saved[] = [$mark, $seconds];
    }
}
