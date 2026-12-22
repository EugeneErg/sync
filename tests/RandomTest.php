<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Tests\World\Client;
use EugeneErg\Sync\Tests\World\Stage;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\RandomException;
use Random\Randomizer;
use ReflectionException;
use stdClass;

/**
 * However the data change and the answers get lost, a client holds what a whole answer would give.
 *
 * @internal
 */
#[CoversNothing]
final class RandomTest extends TestCase
{
    private const array REPLIES = ['page' => ['size' => 2], 'repeat' => 4];
    private const array READS = [
        'books' => ['name' => 'books', 'page' => ['size' => 3], 'select' => [
            'title' => true, 'price' => true, 'cost' => true, 'extra' => true,
            'author' => ['select' => ['name' => true, 'best' => ['select' => ['title' => true]]]],
            'reviews' => ['page' => ['size' => 2], 'select' => ['text' => true]],
            'editions' => ['select' => ['year' => true]],
        ]],
        'book' => ['name' => 'book', 'args' => ['id' => '2'], 'select' => ['title' => true, 'author' => ['select' => ['name' => true]]]],
        'comments' => ['name' => 'comments', 'page' => ['size' => 3], 'select' => ['text' => true, 'replies' => self::REPLIES]],
    ];

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws RandomException
     * @throws ReflectionException
     */
    #[DataProvider('provideClientHoldsTheWholeAnswerCases')]
    public function testClientHoldsTheWholeAnswer(int $seed): void
    {
        $random = new Randomizer(new Mt19937($seed));
        $stage = new Stage(Stage::data());
        $browsers = array_map(static fn(): array => array_map(static fn(): Client => new Client(), self::READS), ['phone' => 0, 'laptop' => 1]);
        $kinds = ['full' => 0, 'delta' => 0, 'same' => 0];
        $user = 'anna';

        for ($step = 0; $step < 334; ++$step) {
            $this->change($stage, $random, $step);
            $user = $random->getInt(0, 30) === 0 ? ($user === 'anna' ? 'admin' : 'anna') : $user;

            if ($random->getInt(0, 40) === 0) {
                $stage->marks->kept = [];
            }

            // one user in two browsers, each reads when it likes
            $clients = $browsers[$random->getInt(0, 1) === 0 ? 'phone' : 'laptop'];

            foreach (self::READS as $name => $read) {
                $answer = $stage->portion([...$read, 'mark' => $clients[$name]->mark], $user);

                if ($random->getInt(0, 4) === 0) {
                    continue; // the answer is lost
                }

                self::assertIsString($answer->kind);
                $kinds[$answer->kind] = ($kinds[$answer->kind] ?? 0) + 1;
                $clients[$name]->apply($answer);
                $whole = new Client();
                $whole->apply($stage->portion($read, $user));
                self::assertSame(Canonical::json($whole->whole()), Canonical::json($clients[$name]->whole()), "seed {$seed}, step {$step}, {$name}");
            }
        }

        self::assertGreaterThan(20, min($kinds['full'] ?? 0, $kinds['delta'] ?? 0, $kinds['same'] ?? 0));
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws RandomException
     * @throws ReflectionException
     */
    #[DataProvider('provideClientHoldsTheWholeAnswerCases')]
    public function testUsersDoNotMixInOneServer(int $seed): void
    {
        $random = new Randomizer(new Mt19937($seed));
        $stage = new Stage(Stage::data());
        $clients = array_map(static fn(): array => array_map(static fn(): Client => new Client(), self::READS), ['anna' => 0, 'admin' => 1]);

        for ($step = 0; $step < 200; ++$step) {
            $this->change($stage, $random, $step);

            foreach ($stage->world->data->all('book') as $book) {
                $stage->world->data->put('book', $book->key, ['cost' => "secret {$step}"]);
            }

            $user = $random->getInt(0, 1) === 0 ? 'anna' : 'admin';

            foreach (self::READS as $name => $read) {
                $answer = $stage->portion([...$read, 'mark' => $clients[$user][$name]->mark], $user);
                $clients[$user][$name]->apply($answer);
                $whole = new Client();
                $whole->apply($stage->portion($read, $user));
                self::assertSame(Canonical::json($whole->whole()), Canonical::json($clients[$user][$name]->whole()), "seed {$seed}, step {$step}, {$user}, {$name}");

                if ($user === 'anna') {
                    self::assertStringNotContainsString('secret', Canonical::json($answer));
                }

                // a mark of the other user gives nothing: the answer is whole and by the rights of who asks
                $stolen = $stage->portion([...$read, 'mark' => $clients[$user === 'anna' ? 'admin' : 'anna'][$name]->mark], $user);
                self::assertSame('full', $stolen->kind);
            }
        }
    }

    /**
     * Two clients over the same books: answers are lost, commands are repeated, others change the books. Every command is
     * done at most once, and one done over a book means that nobody else has changed it since the version seen.
     *
     * @throws JsonException
     * @throws Malformed
     * @throws RandomException
     * @throws ReflectionException
     */
    #[DataProvider('provideClientHoldsTheWholeAnswerCases')]
    public function testNobodyOverwritesOthers(int $seed): void
    {
        $random = new Randomizer(new Mt19937($seed));
        $stage = new Stage(Stage::data(), journaled: true);
        $users = ['phone_________________________' => 'anna', 'laptop________________________' => 'anna', 'tablet________________________' => 'boris'];
        $seq = array_map(static fn(): int => 0, $users);

        // what the client has read last: the version of the book and its own commands after that
        $seen = array_map(static fn(): array => [1 => [1, []], 2 => [1, []]], $users);
        $queue = array_map(static fn(): array => [], $users);
        $owners = [1 => [], 2 => []]; // who has made every version of the book
        $counts = ['done' => 0, 'conflict' => 0, 'repeated' => 0];

        for ($step = 0; $step < 400; ++$step) {
            $client = array_keys($users)[$random->getInt(0, 2)];
            $user = $users[$client];
            $book = $random->getInt(1, 2);
            $action = $random->getInt(0, 9);

            if ($action === 0) {
                $revision = $stage->world->data->find('book', $book)?->int('revision') ?? 0;
                $stage->world->data->put('book', $book, ['revision' => $revision + 1]);
                $owners[$book][$revision + 1] = 'nobody';
            } elseif ($action < 4) {
                $answer = $stage->read(['client' => $client, 'reads' => ['b' => ['name' => '$record', 'args' => ['type' => 'book', 'key' => (string) $book], 'select' => ['title' => true]]]], $user);
                $done = array_filter(array_column(\is_array($answer->outcomes) ? $answer->outcomes : [], 'seq'), is_int(...));
                $seen[$client][$book] = [$stage->world->data->find('book', $book)?->int('revision') ?? 0, array_values(array_diff($seen[$client][$book][1] ?? [], $done))];
            } elseif ($action < 7) {
                $number = $seq[$client] = ($seq[$client] ?? 0) + 1;
                [$version, $own] = $seen[$client][$book] ?? [1, []];
                $queue[$client][] = ['seq' => $number, 'name' => 'renameBook', 'args' => ['id' => (string) $book, 'title' => "{$client} {$number}"], 'seen' => [['t' => 'book', 'k' => (string) $book, 'version' => $version, 'own' => $own]]];
                $seen[$client][$book] = [$version, [...$own, $number]];
            } elseif ($queue[$client] !== [] && $queue[$client] !== null) {
                $before = $stage->desk->calls['renameBook'] ?? 0;
                $answer = $stage->command(['client' => $client, 'commands' => $queue[$client]], $user);
                self::assertSame([], $answer->failed);
                self::assertIsArray($answer->outcomes);
                $done = 0;

                foreach ($queue[$client] as $index => $command) {
                    $outcome = $answer->outcomes[$index] ?? null;
                    self::assertInstanceOf(stdClass::class, $outcome);
                    self::assertSame($command['seq'], $outcome->seq);
                    $name = "{$client} {$command['seq']}";
                    $target = (int) $command['args']['id'];

                    if (\in_array($name, $owners[$target] ?? [], true)) {
                        self::assertSame('done', $outcome->status, 'a repeat gets the first answer');
                        ++$counts['repeated'];

                        continue;
                    }

                    [$version, $own] = [$command['seen'][0]['version'], array_map(static fn(int $one): string => "{$client} {$one}", $command['seen'][0]['own'])];
                    $strangers = array_filter($owners[$target] ?? [], static fn(string $owner, int $made): bool => $made > $version && !\in_array($owner, $own, true), ARRAY_FILTER_USE_BOTH);

                    if ($outcome->status === 'done') {
                        self::assertSame([], $strangers, "seed {$seed}, step {$step}: {$name} has overwritten a change of others");
                        $owners[$target][] = $name;
                        $owners[$target] = array_combine(range(2, \count($owners[$target]) + 1), $owners[$target]);
                        ++$counts['done'];
                        ++$done;
                    } else {
                        self::assertNotSame([], $strangers, "seed {$seed}, step {$step}: {$name} is refused for nothing");
                        ++$counts['conflict'];
                    }
                }

                self::assertSame($before + $done, $stage->desk->calls['renameBook'] ?? 0);

                if ($random->getInt(0, 2) > 0) { // otherwise the answer is lost, and all is sent again
                    $queue[$client] = [];
                }
            }
        }

        self::assertGreaterThan(0, min($counts));
    }

    /** @return iterable<array{int}> */
    public static function provideClientHoldsTheWholeAnswerCases(): iterable
    {
        for ($seed = 1; $seed <= 10; ++$seed) {
            yield [$seed];
        }
    }

    /** @throws RandomException */
    private function change(Stage $stage, Randomizer $random, int $step): void
    {
        $data = $stage->world->data;
        $book = $random->getInt(1, 9);
        $comment = $random->getInt(1, 15);

        match ($random->getInt(0, 9)) {
            0 => $data->put('book', $book, [
                'title' => "book {$step}", 'revision' => $step, 'genre' => 'sf', 'author' => $random->getInt(7, 9), 'cost' => "{$step}", 'summary' => '',
                'price' => ['amount' => '5.00', 'currency' => str_repeat('long currency ', $random->getInt(1, 6))], 'extra' => $random->getInt(0, 1) > 0 ? ['$$' => $step] : [$step],
            ]),
            1 => $data->drop('book', $book),
            2 => $data->put('author', $random->getInt(7, 8), ['name' => "author {$step}", 'best' => $book]),
            3 => $data->put('review', $random->getInt(30, 40), ['book' => $book, 'text' => "review {$step}", 'rating' => 1]),
            4 => $data->drop('review', $random->getInt(30, 40)),
            5 => $data->put('comment', $comment, ['text' => "comment {$step}", 'parent' => $random->getInt(0, 2) === 0 ? null : $random->getInt(1, 15)]),
            6 => $data->drop('comment', $comment),
            7 => $data->put('edition', "{$book}-x", ['book' => $book, 'year' => $step]),
            default => null,
        };
    }
}
