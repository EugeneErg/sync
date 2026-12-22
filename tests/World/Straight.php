<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use Closure;
use EugeneErg\Sync\Contracts\Transactions;
use Override;

/** Transactions of a storage without them: only remembers what was opened. */
final class Straight implements Transactions
{
    /** @var list<string> */
    public array $calls = [];

    #[Override]
    public function read(Closure $work): mixed
    {
        $this->calls[] = 'read';

        return $work();
    }

    #[Override]
    public function savepoint(Closure $work): mixed
    {
        $this->calls[] = 'savepoint';

        return $work();
    }
}
