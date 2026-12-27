<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use Closure;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\ForGuests;
use EugeneErg\Sync\Attributes\Needs;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Reading\Context;
use EugeneErg\Sync\Reading\Denied;
use EugeneErg\Sync\Schema\Access;
use EugeneErg\Sync\Schema\CommandMethod;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\Schema\Method;
use EugeneErg\Sync\Schema\ReadMethod;
use EugeneErg\Sync\Schema\Result;
use EugeneErg\Sync\Schema\Schema;
use EugeneErg\Sync\Sync;
use EugeneErg\Sync\Tests\Bureau\Bureau;
use EugeneErg\Sync\Tests\Bureau\Chief;
use EugeneErg\Sync\Tests\Bureau\NewsView;
use EugeneErg\Sync\Tests\Bureau\SecretView;
use EugeneErg\Sync\Tests\World\Office;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\Stage;
use JsonException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\AbstractLogger;
use ReflectionException;
use stdClass;
use Stringable;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class RightsTest extends TestCase
{
    private Bureau $bureau;
    private Chief $chief;
    private Office $office;

    /** @var list<string> */
    private array $log = [];

    /** @throws JsonException */
    #[Override]
    protected function setUp(): void
    {
        $this->bureau = new Bureau();
        $this->chief = new Chief();
        $this->office = new Office(Stage::data());
    }

    /**
     * @param array<string, mixed> $portion
     * @param list<string>         $called
     *
     * @throws JsonException
     * @throws ReflectionException
     */
    #[DataProvider('provideWhoMayReadCases')]
    public function testWhoMayRead(string $user, array $portion, bool $isGiven, array $called): void
    {
        $answer = $this->read($user, $portion);

        self::assertSame($isGiven ? 'full' : 'error', $answer->kind);
        self::assertSame($isGiven ? null : ['code' => 'denied', 'detail' => 'This is not for you to read.'], $isGiven ? null : (array) $answer->error);
        self::assertSame($called, $this->bureau->called);
    }

    /** @return iterable<string, array{string, array<string, mixed>, bool, list<string>}> */
    public static function provideWhoMayReadCases(): iterable
    {
        $secret = ['secret' => ['select' => ['version' => true]]];
        $hints = ['hints' => ['select' => ['version' => true]]];
        $record = ['name' => '$record', 'args' => ['type' => 'secret', 'key' => '7'], 'select' => ['version' => true]];

        yield 'what is open to a guest' => ['', ['name' => 'news', 'select' => new stdClass()], true, ['news']];

        yield 'and to the others too' => ['boris', ['name' => 'news', 'select' => new stdClass()], true, ['news']];

        yield 'nothing is said, so it is closed to a guest' => ['', ['name' => 'papers', 'select' => new stdClass()], false, []];

        yield 'and open to who has signed in' => ['boris', ['name' => 'papers', 'select' => new stdClass()], true, ['papers']];

        yield 'a list behind an open record is closed to a guest' => ['', ['name' => 'news', 'select' => $hints], false, ['news']];

        yield 'and open to who has signed in, as any' => ['boris', ['name' => 'news', 'select' => $hints], true, ['news', 'hints']];

        yield 'a record by its key, a guest' => ['', $record, false, []];

        yield 'a record by its key, without the right' => ['boris', $record, false, []];

        yield 'a record by its key, with it' => ['anna', $record, true, ['secrets']];

        yield 'a link to a record, without the right' => ['boris', ['name' => 'news', 'select' => $secret], false, ['news']];

        yield 'a link to a record, with it' => ['anna', ['name' => 'news', 'select' => $secret], true, ['news', 'secrets']];
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testARightTakenAwayDoesNotWorkAtOnce(): void
    {
        $portion = ['name' => '$record', 'args' => ['type' => 'secret', 'key' => '7'], 'select' => new stdClass()];
        self::assertSame('full', $this->read('anna', $portion)->kind);

        $this->chief->name = 'boris';
        self::assertSame('error', $this->read('anna', $portion)->kind);
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testWhyItIsClosedTheLogTellsAndTheFrontOnlyWhenItIsMade(): void
    {
        $news = Bureau::class . '::papers() is not for guests; if it is, say #[ForGuests].';
        $secrets = Bureau::class . '::secrets() needs ' . Chief::class . ', and boris has it not.';
        $record = ['name' => '$record', 'args' => ['type' => 'secret', 'key' => '7'], 'select' => new stdClass()];

        self::assertSame($news, self::told($this->read('', ['name' => 'papers', 'select' => new stdClass()], true), 'detail'));
        self::assertSame($secrets, self::told($this->read('boris', $record, true), 'detail'));
        $this->read('boris', $record);
        self::assertSame(["sync: a reading was denied: {$news}", "sync: a reading was denied: {$secrets}", "sync: a reading was denied: {$secrets}"], $this->log);
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testWhoMayDoACommand(): void
    {
        self::assertEquals((object) ['seq' => 1, 'status' => 'rejected', 'error' => (object) ['code' => 'denied', 'detail' => 'This is not for you to do.']], $this->command('boris', 'burn'));
        self::assertSame([], $this->bureau->called);
        self::assertSame('done', $this->command('anna', 'burn')->status);
        self::assertSame(['burn'], $this->bureau->called);
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testACommandOverARecordHeMayNotSeeIsRefusedAndNotRepeated(): void
    {
        $refused = $this->command('boris', 'readSecret', ['id' => '7']);
        self::assertSame('rejected', $refused->status);
        self::assertSame('denied', self::told($refused, 'code'));
        self::assertSame([], $this->bureau->called);
        self::assertSame('done', $this->command('anna', 'readSecret', ['id' => '7'])->status);
    }

    /** @throws Denied */
    public function testWhoHasSignedIn(): void
    {
        $account = new Account('anna');
        self::assertSame($account, (new Context($account))->signedIn());

        $this->expectExceptionObject(new Denied('A guest has asked for what is only of those who have signed in.'));
        (new Context(null))->signedIn();
    }

    /** @throws ReflectionException */
    public function testTheRightsAreKnownBeforeTheyAreAsked(): void
    {
        self::assertSame([Chief::class], Compiler::compile([Bureau::class])->rights());
        self::assertSame([], Compiler::compile([])->rights());

        $method = static fn(string $right): Method => new Method(Bureau::class, 'method', [], null, Result::Records, false, new Access(right: $right)); // @phpstan-ignore argument.type
        $command = new CommandMethod('same', Bureau::class, 'method', [], null, [], null, true, access: new Access(right: 'E')); // @phpstan-ignore argument.type
        $schema = new Schema([], ['same' => new ReadMethod('same', NewsView::class, $method('A'))], [NewsView::class => $method('B')], [NewsView::class => ['same' => $method('C')], SecretView::class => ['same' => $method('D')]], ['same' => $command], '');
        self::assertSame(['A', 'B', 'C', 'D', 'E'], $schema->rights(), 'of all, though their names are the same');
    }

    /** @throws ReflectionException */
    #[DataProvider('provideWhatCannotBeIsSaidCases')]
    public function testWhatCannotBeIsSaid(object $service, string $message): void
    {
        $this->expectExceptionObject(new InvalidSchema($service::class . "::method(): {$message}"));
        Compiler::compile([$service::class]);
    }

    /** @return iterable<string, array{object, string}> */
    public static function provideWhatCannotBeIsSaidCases(): iterable
    {
        yield 'a command for guests' => [new class {
            #[Command('do'), ForGuests]
            public function method(): void {}
        }, '#[ForGuests] is for a method that reads; a guest gives no commands.'];

        yield 'guests of nothing' => [new class {
            #[ForGuests]
            public function method(): void {}
        }, '#[ForGuests] is for a method that reads; a guest gives no commands.'];

        yield 'both' => [new class {
            /** @return list<NewsView> */
            #[Read('news', NewsView::class), ForGuests, Needs(Chief::class)]
            public function method(): array
            {
                return [];
            }
        }, 'a guest has no rights, so choose #[ForGuests] or #[Needs].'];

        yield 'a right to nothing' => [new class {
            #[Needs(Chief::class)]
            public function method(): void {}
        }, '#[Needs] is for a method that reads or does a command.'];

        yield 'not a right' => [new class {
            #[Command('do'), Needs(stdClass::class)] // @phpstan-ignore argument.type
            public function method(): void {}
        }, 'stdClass must be a class which implements EugeneErg\Sync\Contracts\Right.'];
    }

    private static function told(stdClass $answer, string $field): mixed
    {
        self::assertInstanceOf(stdClass::class, $answer->error);

        return get_object_vars($answer->error)[$field] ?? null;
    }

    /**
     * @param array<string, mixed> $portion
     *
     * @throws JsonException
     * @throws ReflectionException
     */
    private function read(string $user, array $portion, bool $debug = false): stdClass
    {
        $answer = $this->ask('/sync/read', $user, ['reads' => ['p' => $portion]], $debug)->reads ?? null;
        self::assertInstanceOf(stdClass::class, $answer);
        self::assertInstanceOf(stdClass::class, $answer->p);

        return $answer->p;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws JsonException
     * @throws ReflectionException
     */
    private function command(string $user, string $name, array $arguments = []): stdClass
    {
        $answer = $this->ask('/sync/commands', $user, ['client' => str_pad($user . $name, 22, '_'), 'commands' => [['seq' => 1, 'name' => $name, 'args' => (object) $arguments]]]);
        self::assertSame([], $answer->failed, 'it would be sent again');
        $outcome = \is_array($answer->outcomes) ? $answer->outcomes[0] ?? null : null;
        self::assertInstanceOf(stdClass::class, $outcome);

        return $outcome;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws JsonException
     * @throws ReflectionException
     */
    private function ask(string $path, string $user, array $body, bool $debug = false): stdClass
    {
        $factory = new Psr17Factory();
        $accounts = new class implements Accounts {
            #[Override]
            public function current(ServerRequestInterface $request): ?Account
            {
                $user = $request->getHeaderLine('User');

                return $user === '' ? null : new Account($user);
            }
        };
        $logger = new class (function (string $message): void {
            $this->log[] = $message;
        }) extends AbstractLogger {

            /** @param Closure(string): void $told */
            public function __construct(private readonly Closure $told) {}

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                ($this->told)((string) $message);
            }
        };
        $sync = new Sync(Compiler::compile([Bureau::class]), $accounts, new Services([$this->bureau, $this->chief]), $factory, $factory, Stage::SECRET, work: $this->office, journal: $this->office, logger: $logger, debug: $debug);
        $request = new ServerRequest('POST', $path, ['Sync-Protocol' => '1', 'User' => $user], json_encode($body, JSON_THROW_ON_ERROR));
        $answer = json_decode((string) $sync->handle($request)->getBody(), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(stdClass::class, $answer);

        return $answer;
    }
}
