<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use Closure;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\RecordType;
use EugeneErg\Sync\Schema\Result;
use EugeneErg\Sync\Schema\Schema;
use LogicException;

/**
 * Gathers the portions of one request level by level: one call for every link of a level,
 * however many records and portions need it.
 *
 * @internal
 */
final class Gathering
{
    /** @var array<class-string, array<int|string, Given>> the records found; null as a result means there is none to see */
    private array $found = [];

    /** @var array<string, array<int|string, array{Slice, list<string>}>> the lists and their topics by what was asked and the key of the owner */
    private array $lists = [];

    /** @var array<class-string, Selection> */
    private array $selections = [];

    /** @var list<Task> */
    private array $tasks = [];
    private int $calls = 0;
    private int $records = 0;

    public function __construct(
        private readonly Schema $schema,
        private readonly Calls $methods,
        private readonly Limits $limits,
        private readonly ?Account $account,
    ) {}

    /** @param array<int|string, Portion> $portions */
    public function gather(array $portions): void
    {
        $this->select($portions);

        foreach ($portions as $portion) {
            $this->attempt([$portion], fn() => $this->begin($portion));
        }

        while ($this->tasks !== []) {
            $tasks = $this->tasks;
            $this->tasks = [];
            $ones = [];
            $many = [];

            foreach ($tasks as $task) {
                if ($task->portion->error === null) {
                    $this->attempt([$task->portion], function () use ($task, &$ones, &$many): void {
                        foreach ($this->open($task) as $wanted) {
                            if ($wanted->link->link->many) {
                                $many[$wanted->link->question][] = $wanted;
                            } else {
                                $ones[$wanted->link->link->target][] = $wanted;
                            }
                        }
                    });
                }
            }

            foreach ($ones as $class => $wanted) {
                $this->one($class, $wanted);
            }

            foreach ($many as $question => $wanted) {
                $this->many($question, $wanted);
            }
        }
    }

    /** @throws ReadError */
    private function begin(Portion $portion): void
    {
        $read = $portion->read;

        if ($read === null) {
            $this->beginRecord($portion);

            return;
        }

        $method = $read->method;
        $type = $this->schema->type($read->class);
        $given = $this->methods->call($method, $this->account, $this->selection($type->class), false, $portion->arguments, page: $portion->page);
        $portion->follow($given->topics);
        $this->methods->guard(function () use ($portion, $read, $type, $method, $given): void {
            $result = $given->result;

            if ($method->result === Result::One) {
                $portion->root = $result === null ? null : $this->add($portion, $type, $result, $given->topics, $portion->choice);

                return;
            }

            if ($result instanceof Slice) {
                $portion->end = $result->end;
                $portion->more = $result->more;
                $result = $result->items;
            } elseif (\is_array($result) && \count($result) > $this->limits->list) {
                throw new LogicException("The read '{$read->name}' gave more than {$this->limits->list} records: take Page and return Slice.");
            }

            $root = [];

            foreach (\is_array($result) ? $result : [] as $view) {
                $root[] = $this->add($portion, $type, $view, $given->topics, $portion->choice);
            }

            $portion->root = $root;
        });
    }

    /** @throws ReadError */
    private function beginRecord(Portion $portion): void
    {
        $type = $this->schema->type($portion->choice->class);
        $key = $portion->arguments['key'] ?? null;

        if (!\is_string($key)) {
            throw new ReadError(ErrorCode::InvalidArgs, 'args/key must be a string.');
        }

        if ($type->intKey && (string) (int) $key !== $key) {
            return; // there is no such record
        }

        $this->find($type, [$key => [$portion]]);
        $given = $this->found[$type->class][$key] ?? null;

        if ($given === null) {
            $portion->fail($this->heavy()); // unless the lookup itself has failed

            return;
        }

        $portion->follow($given->topics);

        if ($given->result !== null) {
            $portion->root = $this->methods->guard(fn(): Ref => $this->add($portion, $type, $given->result, $given->topics, $portion->choice));
        }
    }

    /**
     * Writes the fields of the record and tells which links must be found.
     *
     * @return list<Wanted>
     *
     * @throws ReadError
     */
    private function open(Task $task): array
    {
        $type = $this->schema->type($task->choice->class);
        $record = $task->record;

        return $this->methods->guard(function () use ($task, $type, $record): array {
            $properties = get_object_vars($task->view);
            foreach ($task->choice->fields as $name => $field) {
                $value = $properties[$name] ?? null;
                $value = $value instanceof Lazy ? $this->methods->attempt($value->value(...)) : $value;

                if ($value === Hidden::Value) {
                    $record->hidden[$name] = $name;
                } else {
                    $record->values[$name] = Values::of($field, $value, "{$type->class}::\${$name}");
                }
            }

            $wanted = [];
            $own = $this->key($type, $task->view);

            foreach ($task->choice->links as $name => $link) {
                $key = $link->link->many ? $own : $properties[$link->link->name] ?? null;

                if ($key === Hidden::Value) {
                    $record->hidden[$name] = $name;
                } elseif ($key === null) {
                    $record->values[$name] = null;
                } elseif (\is_int($key) || \is_string($key)) {
                    $wanted[] = new Wanted($task->portion, $type, $record, $name, $link, $key);
                } else {
                    throw new LogicException("{$type->class}::\${$link->link->name} must hold the key of a record, " . get_debug_type($key) . ' given.');
                }
            }

            return $wanted;
        });
    }

    /**
     * @param class-string $class
     * @param list<Wanted> $wanted
     */
    private function one(string $class, array $wanted): void
    {
        $type = $this->schema->type($class);
        $needed = [];

        foreach ($wanted as $one) {
            $needed[$one->key][] = $one->portion;
        }

        $this->find($type, $needed);

        foreach ($wanted as $one) {
            $this->attempt([$one->portion], function () use ($class, $type, $one): void {
                $given = $this->found[$class][$one->key] ?? null;

                if ($given === null) {
                    $one->record->values[$one->name] = $one->link->repeat === null ? throw $this->heavy() : Cut::More;

                    return;
                }

                $one->portion->follow($given->topics);
                $one->record->values[$one->name] = match (true) {
                    $given->result === null => null,
                    $this->fits($one, [Record::id($type->name, $one->key)]) => $this->methods->guard(fn(): Ref => $this->add($one->portion, $type, $given->result, $given->topics, $one->link->choice)),
                    default => Cut::More,
                };
            });
        }
    }

    /** @param non-empty-list<Wanted> $wanted */
    private function many(string $question, array $wanted): void
    {
        $type = $this->schema->type($wanted[0]->link->link->target);
        $this->lists($question, $type, $wanted);

        foreach ($wanted as $one) {
            $this->attempt([$one->portion], function () use ($question, $type, $one): void {
                $given = $this->lists[$question][$one->key] ?? null;

                if ($given === null) { // a tree met a limit: maybe there is something
                    $one->record->values[$one->name] = new Items([], null, true);

                    return;
                }

                [$slice, $topics] = $given;
                $one->portion->follow($topics);
                $refs = $this->methods->guard(fn(): ?array => $this->refs($type, $one, $slice, $topics));
                $one->record->values[$one->name] = match (true) {
                    $refs === null => new Items([], null, true),
                    $one->link->link->paged => new Items($refs, $slice->end, $slice->more),
                    default => $refs,
                };
            });
        }
    }

    /**
     * @param list<string> $topics
     *
     * @return null|list<Ref> null when the list does not fit into its tree
     *
     * @throws ReadError
     */
    private function refs(RecordType $type, Wanted $one, Slice $slice, array $topics): ?array
    {
        $ids = array_map(fn(object $view): string => Record::id($type->name, $this->key($type, $view)), $slice->items);

        if (!$this->fits($one, $ids)) {
            return null;
        }

        return array_map(fn(object $view): Ref => $this->add($one->portion, $type, $view, $topics, $one->link->choice), $slice->items);
    }

    /**
     * Whether a tree may take the records; one it has already opened costs nothing.
     *
     * @param list<string> $ids
     */
    private function fits(Wanted $one, array $ids): bool
    {
        $link = $one->link;

        if ($link->repeat === null) {
            return true;
        }

        $left = $one->portion->left[$link] ?? $link->repeat;
        $fresh = \count(array_filter(array_unique($ids), static fn(string $id): bool => !$one->portion->isOpened($id, $link->choice)));

        if ($fresh > min($left, $this->limits->records - $this->records)) {
            return false;
        }

        $one->portion->left[$link] = $left - $fresh;

        return true;
    }

    /**
     * Finds the records which are not found yet.
     *
     * @param array<int|string, list<Portion>> $needed the portions by the key they need
     */
    private function find(RecordType $type, array $needed): void
    {
        $missing = array_diff_key($needed, $this->found[$type->class] ?? []);

        foreach (array_chunk($missing, $this->limits->lookup, true) as $chunk) {
            if (!$this->mayCall()) {
                return;
            }

            $this->attempt(array_merge(...array_values($chunk)), function () use ($type, $chunk): void {
                $keys = array_map(static fn(int|string $key): int|string => $type->intKey ? $key : (string) $key, array_keys($chunk));
                $given = $this->methods->call($this->schema->lookup($type->class), $this->account, $this->selection($type->class), false, keys: $keys);
                $views = $this->methods->guard(function () use ($type, $chunk, $given): array {
                    $views = [];

                    foreach (\is_array($given->result) ? $given->result : [] as $view) {
                        $key = $this->key($type, $view);

                        if (!isset($chunk[$key])) {
                            throw new LogicException("The #[Lookup] of {$type->class} gave the record {$key}, which nobody asked for.");
                        }

                        $views[$key] = $view;
                    }

                    return $views;
                });

                foreach ($keys as $key) {
                    $this->found[$type->class][$key] = new Given($views[$key] ?? null, $given->topics);
                }
            });
        }
    }

    /**
     * Asks for the lists of the owners which are not known yet.
     *
     * @param non-empty-list<Wanted> $wanted
     */
    private function lists(string $question, RecordType $type, array $wanted): void
    {
        [$link, $owner] = [$wanted[0]->link, $wanted[0]->owner];
        $portions = [];
        $owners = [];

        foreach ($wanted as $one) {
            if (!isset($this->lists[$question][$one->key])) {
                $portions[] = $one->portion;
                $owners[$one->key] = $one->key;
            }
        }

        if ($link->page !== null) {
            $most = intdiv($this->limits->records, $link->page->size);

            if ($link->repeat !== null) {
                $owners = \array_slice($owners, 0, $most, true);
            } elseif (\count($owners) > $most) {
                $this->fail($portions, new ReadError(ErrorCode::TooMany, "'{$link->link->name}' of " . \count($owners) . " records by {$link->page->size} is more than an answer holds."));

                return;
            }
        }

        if ($owners === []) {
            return;
        }

        if (!$this->mayCall()) {
            if ($link->repeat === null) {
                $this->fail($portions, $this->heavy());
            }

            return;
        }

        $this->attempt($portions, function () use ($question, $type, $owner, $link, $owners): void {
            $given = $this->methods->call(
                $this->schema->list($owner->class, $link->link->name),
                $this->account,
                $this->selection($type->class),
                true,
                $link->arguments,
                array_values($owners),
                $link->page,
            );
            $lists = \is_array($given->result) ? $given->result : [];
            $strange = array_diff_key($lists, $owners);

            if ($strange !== []) {
                $this->methods->guard(static fn() => throw new LogicException("The #[ListOf({$owner->class}, '{$link->link->name}')] gave a list for " . array_key_first($strange) . ', which nobody asked for: return the lists by the keys of their owners.'));
            }

            foreach ($owners as $key) {
                $slice = $this->methods->guard(fn(): Slice => $this->slice($owner, $link, $lists[$key] ?? []));
                $this->lists[$question][$key] = [$slice, $given->topics];
            }
        });
    }

    private function slice(RecordType $owner, LinkChoice $link, mixed $list): Slice
    {
        $place = "The #[ListOf({$owner->class}, '{$link->link->name}')]";

        if ($list instanceof Slice && $link->link->paged) {
            return $list;
        }

        if (!\is_array($list) || !array_is_list($list) || ($link->link->paged && $list !== [])) {
            throw new LogicException($place . ($link->link->paged ? ' must give a Slice for every owner.' : ' must give a list of records for every owner.'));
        }

        if (\count($list) > $this->limits->list) {
            throw new LogicException("{$place} gave more than {$this->limits->list} records: make it paged.");
        }

        return new Slice(array_map(static fn(mixed $view): object => \is_object($view) ? $view : throw new LogicException("{$place} must give records."), $list));
    }

    /**
     * @param list<string> $topics
     *
     * @throws ReadError
     */
    private function add(Portion $portion, RecordType $type, mixed $view, array $topics, Choice $choice): Ref
    {
        $key = $this->key($type, $view);
        $known = $this->found[$type->class][$key] ?? null;

        if ($known?->result === null) {
            $known = $this->found[$type->class][$key] = new Given($view, $topics);
        }

        $portion->follow($known->topics);
        $id = Record::id($type->name, $key);
        $record = $portion->records[$id] ?? null;

        if ($record === null) {
            if (++$this->records > $this->limits->records) {
                throw new ReadError(ErrorCode::TooMany, "The answer holds more than {$this->limits->records} records.");
            }

            $record = $portion->records[$id] = new Record($type->name, (string) $key);
        }

        if ($portion->open($id, $choice) && \is_object($known->result)) {
            $this->tasks[] = new Task($portion, $record, $known->result, $choice);
        }

        return new Ref($record);
    }

    private function key(RecordType $type, mixed $view): int|string
    {
        if (!$view instanceof $type->class) {
            throw new LogicException("A record of {$type->class} is expected, " . get_debug_type($view) . ' given.');
        }

        $key = get_object_vars($view)[$type->key] ?? null;

        return \is_int($key) || \is_string($key) ? $key : throw new LogicException("{$type->class}::\${$type->key} holds no key.");
    }

    private function mayCall(): bool
    {
        return ++$this->calls <= $this->limits->calls;
    }

    private function heavy(): ReadError
    {
        return new ReadError(ErrorCode::TooHeavy, "The request needs more than {$this->limits->calls} calls of the project: ask for fewer links.");
    }

    /**
     * @param array<Portion>   $portions
     * @param Closure(): mixed $work
     */
    private function attempt(array $portions, Closure $work): void
    {
        try {
            if (array_filter($portions, static fn(Portion $portion): bool => $portion->error === null) !== []) {
                $work();
            }
        } catch (ReadError $error) {
            $this->fail($portions, $error);
        }
    }

    /** @param array<Portion> $portions */
    private function fail(array $portions, ReadError $error): void
    {
        foreach ($portions as $portion) {
            $portion->fail($error);
        }
    }

    /** @param class-string $class */
    private function selection(string $class): Selection
    {
        return $this->selections[$class] ?? new Selection([]);
    }

    /** @param array<int|string, Portion> $portions */
    private function select(array $portions): void
    {
        $fields = [];
        $seen = [];
        $choices = [];

        foreach ($portions as $portion) {
            $choices[] = $portion->choice;
        }

        while (null !== $choice = array_pop($choices)) {
            $number = spl_object_id($choice);

            if (isset($seen[$number])) {
                continue;
            }

            $seen[$number] = $number;
            $fields[$choice->class] = ($fields[$choice->class] ?? []) + $choice->fields;

            foreach ($choice->links as $link) {
                $choices[] = $link->choice;
            }
        }

        foreach ($fields as $class => $names) {
            $this->selections[$class] = new Selection($names);
        }
    }
}
