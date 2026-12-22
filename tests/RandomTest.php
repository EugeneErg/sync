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
