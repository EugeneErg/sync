<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Testing;

use LogicException;

/** A command the server has done. */
final readonly class Done
{
    /**
     * @internal by {@see Front::run()}
     *
     * @param array<mixed> $ids
     */
    public function __construct(public mixed $result, private array $ids) {}

    /** @return string the real key of the record created under a temporary id */
    public function key(string $newId): string
    {
        $key = $this->ids[$newId] ?? null;

        return \is_string($key) ? $key : throw new LogicException("The command has created nothing under {$newId}.");
    }
}
