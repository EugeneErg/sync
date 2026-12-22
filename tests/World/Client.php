<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use LogicException;
use stdClass;

/** Keeps one portion as a client does: applies the answers and builds the objects from the links. */
final class Client
{
    public ?string $mark = null;
    public mixed $root = null;
    public mixed $end = null;
    public mixed $more = null;

    /** @var array<string, stdClass> */
    private array $records = [];

    public function apply(stdClass $answer): void
    {
        $this->mark = \is_string($answer->mark) ? $answer->mark : null;

        if ($answer->kind === 'same') {
            return;
        }

        if ($answer->kind === 'full') {
            $this->records = [];
        }

        $refs = \is_array($answer->refs) ? $answer->refs : [];
        $names = [];

        foreach ($refs as $number => $ref) {
            if ($ref instanceof stdClass && \is_string($ref->t ?? null) && \is_string($ref->k ?? null)) {
                $names[$number] = "{$ref->t}:{$ref->k}";
            }
        }

        foreach ($refs as $number => $ref) {
            if ($ref instanceof stdClass && isset($names[$number], $ref->v)) {
                $this->records[$names[$number]] = (object) ['v' => $this->linked($ref->v, $names, $refs), 'x' => $ref->x ?? []];
            }
        }

        foreach (\is_array($answer->gone ?? null) ? $answer->gone : [] as $gone) {
            unset($this->records[implode(':', \is_array($gone) ? array_filter($gone, is_string(...)) : [])]);
        }

        if (property_exists($answer, 'root')) {
            $this->root = $this->linked($answer->root, $names, $refs);
        }

        [$this->end, $this->more] = [$answer->end ?? null, $answer->more ?? null];
    }

    /** Everything the client holds, in the order which does not matter. */
    public function whole(): mixed
    {
        ksort($this->records);

        return [$this->root, $this->records, $this->end, $this->more];
    }

    /**
     * @param array<string> $names
     * @param array<mixed>  $refs
     */
    private function linked(mixed $value, array $names, array $refs): mixed
    {
        if (\is_array($value)) {
            return array_map(fn(mixed $inner): mixed => $this->linked($inner, $names, $refs), $value);
        }

        if (!$value instanceof stdClass) {
            return $value;
        }

        $fields = get_object_vars($value);
        $key = \count($fields) === 1 ? (string) array_key_first($fields) : '';

        if ($key === '$') {
            $number = reset($fields);
            $ref = \is_int($number) ? $refs[$number] ?? null : null;

            if (!\is_int($number) || !$ref instanceof stdClass) {
                throw new LogicException('A link to nowhere.');
            }

            return isset($names[$number]) ? "-> {$names[$number]}" : $this->linked($ref->v, $names, $refs);
        }

        if ($key !== '' && trim($key, '$') === '') {
            return (object) [substr($key, 1) => $this->linked(reset($fields), $names, $refs)];
        }

        return (object) array_map(fn(mixed $inner): mixed => $this->linked($inner, $names, $refs), $fields);
    }
}
