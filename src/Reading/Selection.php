<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * The fields the front asks of a type anywhere in the request.
 *
 * @internal
 */
final readonly class Selection
{
    /** @param array<string, mixed> $fields the fields are its keys */
    public function __construct(private array $fields) {}

    public function has(string $field): bool
    {
        return \array_key_exists($field, $this->fields);
    }
}
