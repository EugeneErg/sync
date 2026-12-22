<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use EugeneErg\Sync\Reading\Fingerprint;

/** Remembers what was answered; losing it is safe, the next answer is just whole. */
interface Marks
{
    public function find(string $mark): ?Fingerprint;

    /** Saving a known mark again prolongs it. */
    public function save(string $mark, Fingerprint $fingerprint, int $seconds): void;
}
