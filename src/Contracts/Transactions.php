<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use Closure;

interface Transactions
{
    /**
     * One snapshot of the data for everything inside.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function read(Closure $work): mixed;

    /**
     * An exception rolls back to the beginning of the work and is thrown on.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function savepoint(Closure $work): mixed;
}
