<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Attributes\Field;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version;
use EugeneErg\Sync\Commands\Asked;
use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Context;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\Outcome;
use EugeneErg\Sync\Commands\Versions;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Reading\Calls;
use EugeneErg\Sync\Reading\ReadError;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\KeyedHydrator;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Tests\World\Data;
use EugeneErg\Sync\Tests\World\Office;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\Stage;
use EugeneErg\Sync\Tests\World\Straight;
use EugeneErg\Sync\Topics;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionException;
use stdClass;
use Stringable;
use Override;

/**
 * What the stories of the protocol leave to an implementation of the commands.
 *
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class CommandsTest extends TestCase
{
    private const string PHONE = 'phone_________________________';

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideMalformedCases')]
    public function testMalformed(string $message, mixed $request): void
    {
        $this->expectException(Malformed::class);
        $this->expectExceptionMessage($message);
        (new Stage(Stage::data(), new Limits(commands: 2)))->command($request);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function provideMalformedCases(): iterable
    {
        $send = static fn(mixed ...$commands): array => ['client' => self::PHONE, 'commands' => $commands];
        $one = ['seq' => 1, 'name' => 'countBooks'];
        $wrong = 'A command must be an object with seq, a positive number, and name; args must be an object and seen a list.';
        $seen = 'seen must hold t, k, version and own, the numbers of commands.';
        $client = 'client must be 22 to 64 letters, digits, _ and -: 128 random bits made once.';

        yield 'no client' => [$client, ['commands' => []]];

        yield 'short client' => [$client, ['client' => str_repeat('a', 21), 'commands' => []]];

        yield 'long client' => [$client, ['client' => str_repeat('a', 65), 'commands' => []]];

        yield 'strange client' => [$client, ['client' => ':' . str_repeat('a', 22), 'commands' => []]];

        yield 'client with an end of line' => [$client, ['client' => str_repeat('a', 22) . "\n", 'commands' => []]];

        yield 'no commands' => ['commands must be a list.', ['client' => self::PHONE]];

        yield 'too many' => ['A request holds at most 2 commands.', $send($one, ['seq' => 2] + $one, ['seq' => 3] + $one)];

        yield 'not an object' => [$wrong, $send(5)];

        yield 'no seq' => [$wrong, $send(['name' => 'countBooks'])];

        yield 'zero seq' => [$wrong, $send(['seq' => 0, 'name' => 'countBooks'])];

        yield 'no name' => [$wrong, $send(['seq' => 1])];

        yield 'args' => [$wrong, $send([...$one, 'args' => [1]])];

        yield 'seen' => [$wrong, $send([...$one, 'seen' => new stdClass()])];

        yield 'seen is not an object' => [$seen, $send([...$one, 'seen' => [5]])];

        yield 'seen has no type' => [$seen, $send([...$one, 'seen' => [['k' => '1']]])];

        yield 'seen has no key' => [$seen, $send([...$one, 'seen' => [['t' => 'book']]])];

        yield 'own' => [$seen, $send([...$one, 'seen' => [['t' => 'book', 'k' => '1', 'own' => 5]]])];

        yield 'own holds texts' => [$seen, $send([...$one, 'seen' => [['t' => 'book', 'k' => '1', 'own' => ['5']]]])];

        yield 'the same number' => ['The commands must go by their numbers.', $send($one, $one)];
    }

    /**
     * @param array<string, mixed> $request
     *
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    #[DataProvider('provideMalformedQuestionAboutOutcomesCases')]
    public function testMalformedQuestionAboutOutcomes(array $request): void
    {
        $this->expectException(Malformed::class);
        $this->expectExceptionMessage('since must be the number of a command and waiting a list of such numbers.');
        (new Stage(Stage::data(), journaled: true))->read(['client' => self::PHONE, 'reads' => new stdClass(), ...$request]);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function provideMalformedQuestionAboutOutcomesCases(): iterable
    {
        yield 'text' => [['since' => '5']];

        yield 'negative' => [['since' => -1]];

        yield 'waiting' => [['waiting' => 5]];

        yield 'waiting for texts' => [['waiting' => [1, '2']]];
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testAsManyAsAllowed(): void
    {
        $stage = new Stage(Stage::data(), new Limits(commands: 2));
        $answer = self::send($stage, ['countBooks'], ['countBooks']);

        self::assertSame(['done', 'done'], self::statuses($answer));
        self::assertSame([], self::statuses($stage->command(['client' => str_repeat('a', 22), 'commands' => []])));
        self::assertSame([], self::statuses($stage->command(['client' => str_repeat('a', 64), 'commands' => []])));
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testSignalsAndWorksOnlyAfterTheEnd(): void
    {
        $stage = new Stage(Stage::data());
        $topics = new Topics(Stage::SECRET);
        $own = $topics->own('anna', self::PHONE);
        $commands = [['renameBook', ['id' => '1', 'title' => 'New']], ['renameBook', ['id' => '1', 'title' => 'taken']], ['breakBook', ['id' => '2']]];
        self::send($stage, ...$commands);

        self::assertSame(['renamed 1'], $stage->desk->afterwards);
        self::assertSame([[$topics->hash('book:1'), $own], [$own]], $stage->signals->rung);

        $stage->signals->rung = [];
        self::send($stage, \array_slice($commands, 0, 1)[0]);
        self::assertSame(['renamed 1'], $stage->desk->afterwards, 'a repeat does nothing');
        self::assertSame([], $stage->signals->rung);
        self::assertNotSame($own, $topics->own('boris', self::PHONE));
        self::assertNotSame($own, $topics->hash(self::PHONE . ':anna'), 'a topic of a project is never the topic of a client');
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testFailuresAreLogged(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<list<mixed>> */
            public array $lines = [];

            /** @param array<mixed> $context */
            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->lines[] = [$level, (string) $message, ...isset($context['exception']) ? ['exception'] : []];
            }
        };
        $stage = new Stage(Stage::data(), logger: $logger);
        $stage->signals->broken = true;
        $answer = self::send($stage, ['countBooks'], ['breakBook', ['id' => '1']], ['closeShop'], ['forget'], ['forgetId', ['id' => 'tmp_1', 'title' => 'New']]);

        self::assertSame(['done', 'rejected', 'done'], self::statuses($answer));
        self::assertSame([
            ['error', 'sync: a work after a command failed: no connection', 'exception'],
            ['error', 'sync: a command failed: the disk is full', 'exception'],
            ['info', 'sync: a command was denied: not an admin', 'exception'],
            ['error', 'sync: a work after a command failed: no connection', 'exception'],
            ['warning', 'sync: ' . World\Desk::class . '::forget() has called neither Context::changed() nor Context::nothingChanged(): the others will not know to read again.'],
            ['error', 'sync: a work after a command failed: no connection', 'exception'],
            ['error', 'sync: a command failed: ' . World\Desk::class . '::forgetId() has not told Context::created() the real id of tmp_1.', 'exception'],
        ], $logger->lines);
        self::assertEquals([
            (object) ['seq' => 2, 'error' => (object) ['code' => 'internal', 'detail' => 'The server failed to do this.']],
            (object) ['seq' => 5, 'error' => (object) ['code' => 'internal', 'detail' => 'The server failed to do this.']],
        ], $answer->failed);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testDebugTellsWhy(): void
    {
        $answer = self::send(new Stage(Stage::data(), debug: true), ['breakBook', ['id' => '1']], ['forget']);

        self::assertEquals([
            (object) ['seq' => 1, 'error' => (object) ['code' => 'internal', 'detail' => 'the disk is full']],
            (object) ['seq' => 2, 'error' => (object) ['code' => 'internal', 'detail' => World\Desk::class . '::forget() has called neither Context::changed() nor Context::nothingChanged(): the others will not know to read again.']],
        ], $answer->failed);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testInterferedWorkBeginsAgain(): void
    {
        $stage = new Stage(Stage::data());
        $rename = ['renameBook', ['id' => '1', 'title' => 'Mine'], [['t' => 'book', 'k' => '1', 'version' => 1, 'own' => []]]];
        $stage->office->meanwhile = static fn() => $stage->world->data->put('book', 1, ['title' => 'Of others', 'revision' => 2]);

        $error = self::first(self::send($stage, $rename))->error;
        self::assertInstanceOf(stdClass::class, $error);
        self::assertSame('conflict', $error->code);
        self::assertSame('Of others', $stage->world->data->find('book', 1)?->text('title'));

        $stage = new Stage(Stage::data());
        $stage->office->meanwhile = static fn() => $stage->world->data->put('book', 9, ['title' => 'Of others', 'revision' => 1]);
        $answer = self::send($stage, ['createBook', ['id' => 'tmp_1', 'title' => 'Mine']]);
        self::assertEquals((object) ['tmp_1' => '10'], self::first($answer)->ids);
        self::assertSame(['created 10'], $stage->desk->afterwards);
        self::assertCount(1, $stage->signals->rung);
    }

    public function testContext(): void
    {
        $account = new Account('anna', $user = new stdClass());
        $context = new Context($account, new CommandId('anna', self::PHONE, 5), ['tmp_1']);

        self::assertSame($user, $context->user());
        self::assertFalse($context->isTold());
        $context->changed('5');
        $context->changed('a');
        $context->changed('5');
        self::assertTrue($context->isTold());
        self::assertSame(['5', 'a'], $context->topics());
        $context->created('tmp_1', 7);
        self::assertSame(['tmp_1' => '7'], $context->ids());

        $keys = [];

        foreach ([['anna', 'phone', 5], ['anna', 'phone', 6], ['anna', 'laptop', 5], ['boris', 'phone', 5], ['anna', 'phone', 5]] as [$who, $client, $seq]) {
            $keys[] = (new Context($account, new CommandId($who, $client, $seq), []))->idempotencyKey();
        }

        self::assertCount(4, array_unique($keys));
        self::assertSame($keys[0], $keys[4] ?? null);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $keys[0]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('created() was told of tmp_2, which is not a #[NewKey] of this command.');
        $context->created('tmp_2', 7);
    }

    #[DataProvider('provideSpoiledEntryIsNoticedCases')]
    public function testSpoiledEntryIsNoticed(string $content): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The journal has not kept the content of an entry as it was.');
        Outcome::of(new Entry('hash', $content));
    }

    /** @return iterable<array{string}> */
    public static function provideSpoiledEntryIsNoticedCases(): iterable
    {
        yield [''];

        yield ['{"answer":5,"versions":{}}'];

        yield ['{"answer":{},"versions":[]}'];
    }

    /** @throws Malformed */
    public function testNameWhichIsNotUtf8(): void
    {
        $this->expectException(Malformed::class);
        $this->expectExceptionMessage('Malformed UTF-8 characters');
        Asked::of((object) ['seq' => 1, 'name' => "\xff"]);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testLookupIsAskedByPartsAndOnce(): void
    {
        $stage = new Stage(Stage::data(), new Limits(lookup: 1));
        self::send($stage, ['joinBooks', ['ids' => ['1', '2', '1']]]);

        self::assertSame(['lookup book' => 4], $stage->world->calls);
    }

    /**
     * @throws JsonException
     * @throws ReadError
     * @throws ReflectionException
     */
    #[DataProvider('provideWrongLookupCases')]
    public function testWrongLookup(string $message, mixed $view): void
    {
        $shop = new WrongShop([$view]);
        $schema = Compiler::compile([WrongShop::class]);
        $office = new Office(new Data([]));
        $calls = new Calls(new Services([$shop]), new KeyedHydrator(new SimpleHydrator()), $office, new NullLogger(), true);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(str_replace('Coin', Coin::class, $message));
        (new Versions($schema, $calls, new Limits(), $office))->now([Coin::class => ['1']], new Account('anna'));
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function provideWrongLookupCases(): iterable
    {
        yield 'not a record' => ['A record of Coin is expected, stdClass given.', new stdClass()];

        yield 'a stranger' => ['The #[Lookup] of Coin gave the record coin:2, which nobody asked for.', new Coin('2', 1)];

        yield 'without a key' => ['The #[Lookup] of Coin gave the record , which nobody asked for.', (new ReflectionClass(Coin::class))->newInstanceWithoutConstructor()];

        yield 'a wrong version' => ['Coin::$edition must be of type date, int given.', new Coin('1', 5)];
    }

    /** @throws JsonException */
    public function testEntryKeepsEverything(): void
    {
        $outcome = new Outcome((object) ['status' => 'done', 'result' => 1.0, 'text' => 'я/'], ['book:1' => [null, '1'], 'book:2' => ['"a"', null]]);
        $entry = $outcome->entry('hash');

        self::assertSame('{"answer":{"status":"done","result":1.0,"text":"я/"},"versions":{"book:1":[null,"1"],"book:2":["\"a\"",null]}}', $entry->content);
        self::assertSame('hash', $entry->hash);
        self::assertEquals($outcome, Outcome::of($entry));
        self::assertSame('{"answer":{},"versions":{}}', (new Outcome(new stdClass()))->entry('')->content);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     * @throws ReflectionException
     */
    public function testOutcomesAreReadInTheSnapshot(): void
    {
        $work = new Straight();
        (new Stage(Stage::data(), work: $work, journaled: true))->read(['client' => self::PHONE, 'reads' => new stdClass()]);
        self::assertSame(['read'], $work->calls);
        self::assertNull((new Stage(Stage::data()))->read(['client' => 5, 'reads' => new stdClass()])->outcomes);
    }

    /**
     * @param array{0: string, 1?: array<string, mixed>, 2?: list<array<string, mixed>>} ...$commands
     *
     * @throws JsonException
     * @throws Malformed
     */
    private static function send(Stage $stage, array ...$commands): stdClass
    {
        $numbered = [];

        foreach (array_values($commands) as $number => $command) {
            $numbered[] = ['seq' => $number + 1, 'name' => $command[0], 'args' => (object) ($command[1] ?? []), 'seen' => $command[2] ?? []];
        }

        return $stage->command(['client' => self::PHONE, 'commands' => $numbered]);
    }

    /** @return list<mixed> */
    private static function statuses(stdClass $answer): array
    {
        return array_map(static fn(mixed $outcome): mixed => $outcome instanceof stdClass ? $outcome->status : null, \is_array($answer->outcomes) ? array_values($answer->outcomes) : []);
    }

    private static function first(stdClass $answer): stdClass
    {
        $first = \is_array($answer->outcomes) ? $answer->outcomes[0] ?? null : null;

        return $first instanceof stdClass ? $first : new stdClass();
    }
}

#[Type('coin')]
final readonly class Coin
{
    public function __construct(#[Key] public string $id, #[Version] #[Field('date')] public mixed $edition) {}
}

/** Gives what it was told to, however wrong. */
final readonly class WrongShop
{
    /** @param array<mixed> $found */
    public function __construct(private array $found) {}

    /**
     * @param list<string> $keys
     *
     * @return array<mixed>
     */
    #[Lookup(Coin::class)]
    public function coins(array $keys): array
    {
        return $this->found;
    }
}
