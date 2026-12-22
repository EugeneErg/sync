<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use DomainException;
use stdClass;

/** A row of the data. */
final readonly class Row
{
    /** @param array<string, mixed> $values */
    public function __construct(public int|string $key, private array $values) {}

    public function raw(string $name): mixed
    {
        $value = $this->values;

        foreach (explode('.', $name) as $part) {
            $value = $value instanceof stdClass ? get_object_vars($value) : $value;
            $value = \is_array($value) ? $value[$part] ?? null : null;
        }

        return $value;
    }

    /** @throws DomainException */
    public function id(): int
    {
        return \is_int($this->key) ? $this->key : throw new DomainException("{$this->key} is not a number.");
    }

    /** @throws DomainException */
    public function text(string $name): string
    {
        $value = $this->raw($name);

        return \is_string($value) ? $value : throw new DomainException("{$name} of {$this->key} is not a text.");
    }

    /** @throws DomainException */
    public function int(string $name): int
    {
        return $this->key($name) ?? throw new DomainException("{$name} of {$this->key} is null.");
    }

    /** @throws DomainException */
    public function key(string $name): ?int
    {
        $value = $this->raw($name);

        return $value === null || \is_int($value) ? $value : throw new DomainException("{$name} of {$this->key} is not a number.");
    }
}
