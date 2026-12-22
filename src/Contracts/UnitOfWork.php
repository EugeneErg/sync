<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use Closure;

/** What the project promises about its data; how it keeps the promise is its own business. */
interface UnitOfWork
{
    /**
     * Everything inside is read as at one moment.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function snapshot(Closure $work): mixed;

    /**
     * All or nothing: an exception leaves no trace of the work and is thrown on. What is written to the journal
     * inside belongs to the work too. When somebody else has changed what the work had read, nobody must notice:
     * the work is undone and called again, so it may be called several times.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function atomic(Closure $work): mixed;

    /**
     * A part of a snapshot or of an atomic work: an exception leaves no trace of the part, is thrown on, and what
     * was done before the part stays as it was.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function attempt(Closure $work): mixed;
}
