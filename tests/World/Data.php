<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

/** The tables of the world. */
final class Data
{
    /** @param array<string, array<int|string, array<string, mixed>>> $tables */
    public function __construct(private array $tables) {}

    /** @param array<string, mixed> $values */
    public function put(string $table, int|string $key, array $values): void
    {
        $this->tables[$table][$key] = [...$this->tables[$table][$key] ?? [], ...$values];
        ksort($this->tables[$table]);
    }

    /** @return array<string, array<int|string, array<string, mixed>>> */
    public function copy(): array
    {
        return $this->tables;
    }

    /** @param array<string, array<int|string, array<string, mixed>>> $tables */
    public function restore(array $tables): void
    {
        $this->tables = $tables;
    }

    public function next(string $table): int
    {
        return max([0, ...array_map(intval(...), array_keys($this->tables[$table] ?? []))]) + 1;
    }

    public function drop(string $table, int|string $key): void
    {
        unset($this->tables[$table][$key]);
    }

    /** @return list<Row> */
    public function all(string $table): array
    {
        $rows = [];

        foreach ($this->tables[$table] ?? [] as $key => $values) {
            $rows[] = new Row($key, $values);
        }

        return $rows;
    }

    public function find(string $table, int|string $key): ?Row
    {
        return $this->some($table, [$key])[0] ?? null;
    }

    /**
     * @param array<int|string> $keys
     *
     * @return list<Row>
     */
    public function some(string $table, array $keys): array
    {
        return array_values(array_filter($this->all($table), static fn(Row $row): bool => \in_array($row->key, $keys, true)));
    }

    /** @return list<Row> */
    public function children(string $table, string $field, ?int $owner): array
    {
        return array_values(array_filter($this->all($table), static fn(Row $row): bool => $row->raw($field) === $owner));
    }
}
