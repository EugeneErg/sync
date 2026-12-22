<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/** A nested value without a key. */
final readonly class Value
{
    /** @param array<string, mixed> $fields */
    public function __construct(public array $fields) {}
}
