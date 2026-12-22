<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use Closure;
use EugeneErg\Sync\Contracts\UnitOfWork;
use Override;

/** Transactions of a storage without them: only remembers what was opened. */
final class Straight implements UnitOfWork
{
    /** @var list<string> */
    public array $calls = [];

    #[Override]
    public function snapshot(Closure $work): mixed
    {
        $this->calls[] = 'read';

        return $work();
    }

    #[Override]
    public function atomic(Closure $work): mixed
    {
        return $work();
    }

    #[Override]
    public function attempt(Closure $work): mixed
    {
        $this->calls[] = 'savepoint';

        return $work();
    }
}
