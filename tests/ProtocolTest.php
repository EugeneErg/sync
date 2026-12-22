<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Tests\World\Stage;
use EugeneErg\Sync\Topics;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use stdClass;

/**
 * The stories every implementation of the protocol passes.
 *
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class ProtocolTest extends TestCase
{
    private const array TOPICS = ['books', 'authors', 'comments', 'book:1', 'book:2', 'book:3', 'book:404', 'author:7', 'author:8', 'author:9', 'book:5', 'book:6', 'book:7', 'book:12'];

    /** @var array<string, string> the names of the marks by the marks */
    private array $marks = [];

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideStoryCases')]
    public function testStory(string $file): void
    {
        $story = json_decode((string) file_get_contents($file), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(stdClass::class, $story);
        self::assertIsString($story->user);
        self::assertIsArray($story->steps);
        $journaled = array_filter($story->steps, static fn(mixed $step): bool => $step instanceof stdClass && isset($step->commands)) !== [];
        $stage = new Stage(Stage::data(), journaled: $journaled);
        $user = $story->user;

        foreach ($story->steps as $number => $step) {
            self::assertInstanceOf(stdClass::class, $step);
            $this->change($stage, $step->change ?? new stdClass());
            $user = \is_string($step->user ?? null) ? $step->user : $user;

            if (isset($step->forget)) {
                $stage->marks->kept = [];
            }

            $stage->world->calls = [];
            $stage->desk->calls = [];
            $answer = $this->named(isset($step->commands) ? $stage->command($step->commands, $user) : $stage->read($this->real($step->request), $user));
            $calls = $stage->world->calls + $stage->desk->calls;

            if (getenv('SYNC_RECORD') === '1') {
                $step->response = $answer;

                if (isset($step->calls)) {
                    $step->calls = (object) $calls;
                }

                continue;
            }

            self::assertSame(Canonical::json($step->response), Canonical::json($answer), "step {$number}");

            if (isset($step->calls)) {
                self::assertSame(Canonical::json($step->calls), Canonical::json((object) $calls), "the calls of step {$number}");
            }
        }

        if (getenv('SYNC_RECORD') === '1') {
            file_put_contents($file, json_encode($story, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        }
    }

    /** @return iterable<string, array{string}> */
    public static function provideStoryCases(): iterable
    {
        $files = glob(__DIR__ . '/../protocol/tests/*.json');

        foreach ($files === false ? [] : $files as $file) {
            yield basename($file, '.json') => [$file];
        }
    }

    private function change(Stage $stage, mixed $change): void
    {
        self::assertInstanceOf(stdClass::class, $change);

        foreach (['put', 'drop'] as $what) {
            $tables = $change->{$what} ?? new stdClass();
            self::assertInstanceOf(stdClass::class, $tables);

            foreach (Stage::fields($tables) as $table => $rows) {
                foreach ($rows instanceof stdClass ? get_object_vars($rows) : [] as $key => $row) {
                    self::assertInstanceOf(stdClass::class, $row);
                    $stage->world->data->put($table, $key, Stage::fields($row));
                }

                foreach (\is_array($rows) ? $rows : [] as $key) {
                    self::assertIsString($key);
                    $stage->world->data->drop($table, $key);
                }
            }
        }
    }

    /** Puts the real marks in place of their names. */
    private function real(mixed $value): mixed
    {
        if (\is_string($value) && str_starts_with($value, '@')) {
            return array_search($value, $this->marks, true);
        }

        return $this->walk($value, $this->real(...));
    }

    /** Puts the names in place of the marks and the topics. */
    private function named(mixed $value): mixed
    {
        if ($value instanceof stdClass && \is_string($value->mark ?? null)) {
            $value->mark = $this->marks[$value->mark] ??= '@m' . (\count($this->marks) + 1);
        }

        if ($value instanceof stdClass && \is_array($value->topics ?? null)) {
            $topics = new Topics(Stage::SECRET);
            $names = array_combine(array_map($topics->hash(...), self::TOPICS), self::TOPICS);
            self::assertSame($value->topics, array_values(array_filter($value->topics, static fn(mixed $topic): bool => \is_string($topic) && isset($names[$topic]))));
            $value->topics = array_map(static fn(string $topic): string => $names[$topic] ?? '', $value->topics);
        }

        return $this->walk($value, $this->named(...));
    }

    /** @param callable(mixed): mixed $change */
    private function walk(mixed $value, callable $change): mixed
    {
        if ($value instanceof stdClass) {
            return (object) array_map($change, get_object_vars($value));
        }

        return \is_array($value) ? array_map($change, $value) : $value;
    }
}
