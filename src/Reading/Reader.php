<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Commands\Outcomes;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Schema\Result;
use EugeneErg\Sync\Schema\Schema;
use EugeneErg\Sync\Topics;
use JsonException;
use Random\Randomizer;
use stdClass;

/**
 * Answers a request to read: gathers its portions and sends what has changed since the marks.
 *
 * @internal
 */
final readonly class Reader
{
    public function __construct(
        private Schema $schema,
        private Calls $calls,
        private Topics $topics,
        private Limits $limits = new Limits(),
        private ?UnitOfWork $work = null,
        private ?Marks $marks = null,
        private ?Journal $journal = null,
        private Randomizer $random = new Randomizer(),
    ) {}

    /**
     * @return array{outcomes: null|list<array<string, mixed>>, reads: stdClass}
     *
     * @throws Malformed
     */
    public function read(stdClass $request, ?Account $account): array
    {
        $asked = $request->reads ?? null;

        if (!$asked instanceof stdClass) {
            throw new Malformed('reads must be an object.');
        }

        $asked = Choices::fields($asked);
        $outcomes = $this->journal === null ? null : Outcomes::asked($request, $account);
        $finished = $this->journal === null ? null : [];

        if (\count($asked) > $this->limits->portions) {
            throw new Malformed("A request holds at most {$this->limits->portions} portions.");
        }

        $answers = [];
        $portions = [];

        foreach ($asked as $name => $portion) {
            try {
                $portions[$name] = $this->portion($portion, $account);
            } catch (ReadError $error) {
                $answers[$name] = self::error($error);
            }
        }

        $gathering = new Gathering($this->schema, $this->calls, $this->limits, $account);
        $gather = function () use ($gathering, $portions, $outcomes, &$finished): void {
            if ($this->journal !== null && $outcomes !== null) {
                $finished = $outcomes->from($this->journal); // of the same moment as the data
            }

            $gathering->gather($portions);
        };
        $this->work === null ? $gather() : $this->work->snapshot($gather);

        $saved = [];

        foreach ($portions as $name => $portion) {
            try {
                if ($portion->error !== null) {
                    throw $portion->error;
                }

                $answers[$name] = $this->calls->guard(function () use ($portion, &$saved): array {
                    return $this->answer($portion, $saved);
                });
            } catch (ReadError $error) {
                $answers[$name] = self::error($error);
            }
        }

        if ($this->marks !== null) {
            ksort($saved, SORT_STRING); // two tabs prolong the same marks: in one order they do not lock each other

            foreach ($saved as $mark => $fingerprint) {
                $this->marks->save($mark, $fingerprint, $this->limits->mark);
            }
        }

        return ['outcomes' => $finished, 'reads' => (object) $answers];
    }

    /**
     * @throws Malformed
     * @throws ReadError
     */
    private function portion(mixed $asked, ?Account $account): Portion
    {
        if (!$asked instanceof stdClass || !\is_string($name = $asked->name ?? null)) {
            throw new Malformed('A portion must be an object with a name.');
        }

        $mark = $asked->mark ?? null;

        if ($mark !== null && !\is_string($mark)) {
            throw new Malformed('mark must be a string or null.');
        }

        $arguments = Choices::arguments($asked->args ?? null, 'args');
        $read = $this->schema->reads[$name] ?? null;

        if ($read === null && $name !== '$record') {
            throw new ReadError(ErrorCode::UnknownRead, "There is no read '{$name}'.");
        }

        $select = $asked->select ?? null;
        $paged = $read?->method->result === Result::Slice;

        if (!$paged && isset($asked->page)) {
            throw new ReadError(ErrorCode::InvalidSelect, "'{$name}' has no pages.");
        }

        try {
            return new Portion(
                $read,
                $arguments,
                Choices::of($this->schema, $this->limits, $read->class ?? $this->recordClass($arguments), $select),
                $paged ? Choices::page($this->limits, $asked->page ?? null, 'page') : null,
                $mark,
                Canonical::hash([$account?->id, $name, $arguments, $select, $this->schema->hash]),
            );
        } catch (JsonException $exception) {
            throw new Malformed($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return class-string
     *
     * @throws ReadError
     */
    private function recordClass(array $arguments): string
    {
        $name = $arguments['type'] ?? null;
        $class = \is_string($name) ? $this->schema->named($name)?->class : null;

        return $class !== null && isset($this->schema->lookups[$class])
            ? $class
            : throw new ReadError(ErrorCode::InvalidArgs, 'args/type must name a type whose records can be found by a key.');
    }

    /**
     * @param array<string, Fingerprint> $saved
     *
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    private function answer(Portion $portion, array &$saved): array
    {
        $topics = $this->topics->hashes($portion->topics);
        $tail = ['topics' => $topics];

        if (\is_array($portion->root)) {
            $tail += ['end' => $portion->end, 'more' => $portion->more];
        }

        $new = new Fingerprint($portion->scope, Writer::hash($portion->root), Canonical::hash($tail), array_map(Writer::hash(...), $portion->records));
        $mark = $portion->mark;
        $old = $mark === null ? null : $this->marks?->find($mark);

        if ($mark === null || $old === null || $old->scope !== $new->scope) {
            return ['kind' => 'full', ...Writer::write($portion, $portion->records, true), 'mark' => $this->mark($new, $saved), ...$tail];
        }

        $changed = array_diff_assoc($new->records, $old->records);
        $gone = array_keys(array_diff_key($old->records, $new->records));

        if ($changed === [] && $gone === [] && $old->root === $new->root && $old->tail === $new->tail) {
            $saved[$mark] = $new;

            return ['kind' => 'same', 'mark' => $mark];
        }

        return [
            'kind' => 'delta',
            ...Writer::write($portion, array_intersect_key($portion->records, $changed), $old->root !== $new->root),
            'gone' => array_map(static fn(string $id): array => explode(':', $id, 2), $gone),
            'mark' => $this->mark($new, $saved),
            ...$tail,
        ];
    }

    /** @param array<string, Fingerprint> $saved */
    private function mark(Fingerprint $fingerprint, array &$saved): ?string
    {
        if ($this->marks === null) {
            return null;
        }

        $mark = rtrim(strtr(base64_encode($this->random->getBytes(16)), '+/', '-_'), '=');
        $saved[$mark] = $fingerprint;

        return $mark;
    }

    /** @return array<string, mixed> */
    private static function error(ReadError $error): array
    {
        $what = ['code' => $error->error->value, 'detail' => $error->getMessage()];

        if ($error->violations !== []) {
            $what['errors'] = $error->violations;
        }

        return ['kind' => 'error', 'error' => $what];
    }
}
