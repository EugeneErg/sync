<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Canonical;
use JsonException;
use stdClass;

/**
 * Writes one portion: gives the numbers to the records and to the values which repeat.
 *
 * @internal
 */
final class Writer
{
    /** A value shorter than this costs less than a link to it. */
    private const int WORTH = 64;

    /** @var array<string, int> */
    private array $numbers = [];

    /** @var array<string, string> the texts of the values met */
    private array $met = [];

    /** @var array<string, string> the texts of the values met more than once */
    private array $repeated = [];

    /** @var list<Record|Value> the refs, in the order of their numbers */
    private array $queue = [];

    /** @param array<string, Record> $whole the records to send whole; the others the client has */
    private function __construct(private readonly Portion $portion, private readonly array $whole) {}

    /**
     * @param array<string, Record> $whole
     *
     * @return array{root?: mixed, refs: list<array<string, mixed>>}
     *
     * @throws JsonException
     */
    public static function write(Portion $portion, array $whole, bool $root): array
    {
        return (new self($portion, $whole))->portion($root);
    }

    /**
     * What the hashes are counted of: a link is told by the type and the key, not by a number.
     *
     * @throws JsonException
     */
    public static function hash(mixed $value): string
    {
        return Canonical::hash(self::plain($value));
    }

    /**
     * @return array{root?: mixed, refs: list<array<string, mixed>>}
     *
     * @throws JsonException
     */
    private function portion(bool $root): array
    {
        foreach ($this->whole as $record) {
            $this->count($record->values);
        }

        $answer = $root ? ['root' => $this->value($this->portion->root)] : [];

        foreach ($this->whole as $record) {
            $this->value(new Ref($record)); // a changed record nobody new points at
        }

        $refs = [];

        for ($number = 0; $number < \count($this->queue); ++$number) {
            $refs[] = $this->ref($this->queue[$number]);
        }

        return [...$answer, 'refs' => $refs];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    private function ref(Record|Value $what): array
    {
        if ($what instanceof Value) {
            return ['v' => $this->fields($what->fields)];
        }

        $ref = ['t' => $what->type, 'k' => $what->key];

        if (!isset($this->whole[$what->id])) {
            return $ref;
        }

        $ref['v'] = $this->fields($what->values);

        return $what->hidden === [] ? $ref : [...$ref, 'x' => array_values($what->hidden)];
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws JsonException
     */
    private function fields(array $fields): stdClass
    {
        return (object) array_map($this->value(...), $fields);
    }

    /** @throws JsonException */
    private function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Ref => $this->link($value->record->id, $value->record),
            $value instanceof Value => $this->nested($value),
            $value instanceof Items => ['items' => array_map($this->value(...), $value->items), 'end' => $value->end, 'more' => $value->more],
            $value instanceof Raw => self::escaped($value->data),
            $value === Cut::More => ['more' => true],
            \is_array($value) => array_map($this->value(...), $value),
            default => $value,
        };
    }

    /** @throws JsonException */
    private function nested(Value $value): mixed
    {
        $text = Canonical::json(self::plain($value));

        return isset($this->repeated[$text]) && \strlen($text) >= self::WORTH ? $this->link($text, $value) : $this->fields($value->fields);
    }

    /** @return array<string, int> */
    private function link(string $id, Record|Value $what): array
    {
        if (!isset($this->numbers[$id])) {
            $this->numbers[$id] = \count($this->queue);
            $this->queue[] = $what;
        }

        return ['$' => $this->numbers[$id]];
    }

    /** @throws JsonException */
    private function count(mixed $value): void
    {
        if ($value instanceof Value) {
            $text = Canonical::json(self::plain($value));

            if (isset($this->met[$text])) {
                $this->repeated[$text] = $text;
            }

            $this->met[$text] = $text;
            $value = $value->fields;
        }

        if (\is_array($value)) {
            array_walk($value, fn(mixed $inner) => $this->count($inner));
        }
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Ref => ['ref' => $value->record->id],
            $value instanceof Value => (object) array_map(self::plain(...), $value->fields),
            $value instanceof Items => ['items' => self::plain($value->items), 'end' => $value->end, 'more' => $value->more],
            $value instanceof Record => ['v' => (object) array_map(self::plain(...), $value->values), 'x' => array_values($value->hidden)],
            $value instanceof Raw => ['raw' => $value->data],
            $value === Cut::More => ['cut' => true],
            \is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    /** Data with the only key of $ signs looks like a link: it gets one more $. */
    private static function escaped(mixed $data): mixed
    {
        $object = $data instanceof stdClass;
        $fields = $object ? get_object_vars($data) : $data;

        if (!\is_array($fields)) {
            return $data;
        }

        $fields = array_map(self::escaped(...), $fields);
        $key = \count($fields) === 1 ? (string) array_key_first($fields) : '';

        if ($key !== '' && trim($key, '$') === '') {
            return ['$' . $key => reset($fields)];
        }

        return $object ? (object) $fields : $fields;
    }
}
