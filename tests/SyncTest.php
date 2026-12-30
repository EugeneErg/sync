<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Unauthenticated;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Sync;
use EugeneErg\Sync\Tests\World\Bell;
use EugeneErg\Sync\Tests\World\Data;
use EugeneErg\Sync\Tests\World\Desk;
use EugeneErg\Sync\Tests\World\Memory;
use EugeneErg\Sync\Tests\World\Office;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\SlowStream;
use EugeneErg\Sync\Tests\World\Stage;
use EugeneErg\Sync\Tests\World\Straight;
use EugeneErg\Sync\Tests\World\World;
use JsonException;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\NullLogger;
use ReflectionException;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class SyncTest extends TestCase
{
    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testReads(): void
    {
        $response = $this->sync()->handle(self::request('{"reads":{"b":{"name":"book","args":{"id":"1"},"select":{"title":true,"price":true}}}}'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['Content-Type' => ['application/json'], 'Cache-Control' => ['no-store']], $response->getHeaders());
        self::assertMatchesRegularExpression('~^\{"outcomes":null,"reads":\{"b":\{"kind":"full","root":\{"\$":0\},"refs":\[\{"t":"book","k":"1","v":\{.+\}\}\],"mark":"[\w-]{22}","topics":\["[\w-]{22}"\]\}\}\}$~', (string) $response->getBody());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testTextsAreWrittenAsTheyAre(): void
    {
        $data = Stage::data();
        $data->put('book', '1', ['title' => 'Дом / Home']);
        $response = $this->sync(new World($data))->handle(self::request('{"reads":{"b":{"name":"book","args":{"id":"1"},"select":{"title":true}}}}'));

        self::assertStringContainsString('"title":"Дом / Home"', (string) $response->getBody());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    #[DataProvider('provideRefusedCases')]
    public function testRefused(int $status, string $code, string $detail, ServerRequestInterface $request): void
    {
        $response = $this->sync(limits: new Limits(body: 100))->handle($request);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame(['application/problem+json'], $response->getHeader('Content-Type'));
        self::assertSame(['type' => 'about:blank', 'status' => $status, 'code' => $code, 'detail' => $detail], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{int, string, string, ServerRequestInterface}>
     *
     * @throws RuntimeException
     */
    public static function provideRefusedCases(): iterable
    {
        $good = '{"reads":{}}';

        yield 'path' => [404, 'not_found', 'There is nothing here.', self::request($good, path: '/sync')];

        yield 'method' => [405, 'method_not_allowed', 'Send it by POST.', self::request($good, method: 'GET')];

        yield 'no protocol' => [400, 'protocol_missing', 'The header Sync-Protocol is required.', self::request($good, protocol: null)];

        yield 'protocol' => [400, 'protocol_unsupported', 'This server speaks the protocol 1.', self::request($good, protocol: '2')];

        yield 'stranger' => [401, 'unauthenticated', 'Sign in first.', self::request($good)->withHeader('User', 'stranger')];

        yield 'not json' => [400, 'malformed', 'The body is not JSON: Syntax error', self::request('{')];

        yield 'list' => [400, 'malformed', 'The body must be an object.', self::request('[]')];

        yield 'no reads' => [400, 'malformed', 'reads must be an object.', self::request('{}')];

        yield 'large' => [413, 'too_large', 'The body is larger than 100 bytes.', self::request(str_pad($good, 101))];

        yield 'broken stream' => [400, 'malformed', 'The body cannot be read.', self::request($good)->withBody(self::slow($good, true))];
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     * @throws RuntimeException
     */
    public function testBodyIsReadToTheLimit(): void
    {
        $body = str_pad('{"reads":{}}', 100);

        self::assertSame(200, $this->sync(limits: new Limits(body: 100))->handle(self::request($body))->getStatusCode());
        self::assertSame(200, $this->sync(limits: new Limits(body: 100))->handle(self::request('')->withBody(self::slow($body)))->getStatusCode());
        self::assertSame(413, $this->sync(limits: new Limits(body: 98))->handle(self::request('')->withBody(self::slow($body)))->getStatusCode()); // 98 is 14 times by 7
        self::assertSame(413, $this->sync(limits: new Limits(body: 99))->handle(self::request('')->withBody(self::slow($body)))->getStatusCode());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testDeepDataFitsIntoAnAnswer(): void
    {
        $data = Stage::data();
        $data->put('book', 1, ['extra' => array_reduce(range(1, 500), static fn(array $deep): array => [$deep], [])]);
        $response = $this->sync(new World($data))->handle(self::request('{"reads":{"b":{"name":"book","args":{"id":"1"},"select":{"extra":true}}}}'));

        self::assertStringContainsString('"extra":' . str_repeat('[', 501) . str_repeat(']', 501), (string) $response->getBody());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testAccountIsWhoReads(): void
    {
        $body = '{"reads":{"b":{"name":"secrets","select":{}}}}';

        self::assertStringContainsString('"kind":"full"', (string) $this->sync()->handle(self::request($body)->withHeader('User', 'admin'))->getBody());
        self::assertStringContainsString('"code":"denied"', (string) $this->sync()->handle(self::request($body))->getBody());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testServicesReachTheReader(): void
    {
        $marks = new Memory();
        $transactions = new Straight();
        $factory = new Psr17Factory();
        $response = (new Sync(Compiler::compile([World::class]), $this->accounts(), new Services([new World(Stage::data())]), $factory, $factory, Stage::SECRET, new SimpleHydrator(), $transactions, $marks, logger: new NullLogger(), path: '/api', debug: true))
            ->handle(self::request('{"reads":{"b":{"name":"broken","select":{}}}}', path: '/api/read'))
        ;

        self::assertStringContainsString('the table is on fire', (string) $response->getBody());
        self::assertSame(['read', 'savepoint'], $transactions->calls);

        $silent = new Sync(Compiler::compile([World::class]), $this->accounts(), new Services([new World(Stage::data())]), $factory, $factory, Stage::SECRET, marks: $marks);
        self::assertStringNotContainsString('fire', (string) $silent->handle(self::request('{"reads":{"b":{"name":"broken","select":{}}}}'))->getBody());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testCommands(): void
    {
        $data = Stage::data();
        $office = new Office($data);
        $bell = new Bell();
        $factory = new Psr17Factory();
        $services = new Services([new World($data), new Desk($data)]);
        $sync = new Sync(Compiler::compile([World::class, Desk::class]), $this->accounts(), $services, $factory, $factory, Stage::SECRET, work: $office, journal: $office, signals: $bell);
        $body = '{"client":"phone_________________________","since":0,"reads":{},"commands":[{"seq":1,"name":"countBooks"}]}';
        $outcome = '[{"seq":1,"status":"done","ids":{},"result":5,"topics":[]}]';

        $response = $sync->handle(self::request($body, path: '/sync/commands'));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"outcomes":' . $outcome . ',"failed":[]}', (string) $response->getBody());
        self::assertSame([], $bell->rung, 'nothing has changed');
        self::assertSame('{"outcomes":' . $outcome . ',"reads":{}}', (string) $sync->handle(self::request($body))->getBody());

        $sync->handle(self::request('{"client":"laptop________________________","commands":[{"seq":1,"name":"reviseBook","args":{"id":"1"}}]}', path: '/sync/commands'));
        self::assertCount(1, $bell->rung);

        self::assertSame(401, $sync->handle(self::request($body, path: '/sync/commands')->withHeader('User', 'guest'))->getStatusCode());
        self::assertSame('{"outcomes":[],"reads":{}}', (string) $sync->handle(self::request($body)->withHeader('User', 'guest'))->getBody());
        self::assertSame(400, $sync->handle(self::request('{}', path: '/sync/commands'))->getStatusCode());
        self::assertSame(404, $sync->handle(self::request($body, path: '/sync/other'))->getStatusCode());
        self::assertSame(404, $this->sync()->handle(self::request($body, path: '/sync/commands'))->getStatusCode(), 'there are no commands');
    }

    /**
     * @param array{work?: UnitOfWork, journal?: Journal} $given
     * @param list<class-string>                          $services
     *
     * @throws JsonException
     * @throws ReflectionException
     */
    #[DataProvider('provideCommandsNeedBothCases')]
    public function testCommandsNeedBoth(array $given, array $services): void
    {
        $factory = new Psr17Factory();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The commands need both a Journal and the UnitOfWork which keeps it together with the data');
        new Sync(Compiler::compile($services), $this->accounts(), new Services([]), $factory, $factory, Stage::SECRET, ...$given);
    }

    /** @return iterable<string, array{array{work?: UnitOfWork, journal?: Journal}, list<class-string>}> */
    public static function provideCommandsNeedBothCases(): iterable
    {
        $office = new Office(new Data([]));

        yield 'nothing' => [[], [World::class, Desk::class]];

        yield 'no journal' => [['work' => $office], [World::class, Desk::class]];

        yield 'no work' => [['journal' => $office], [World::class, Desk::class]];

        yield 'a journal without a work, and no commands' => [['journal' => $office], [World::class]];
    }

    private static function request(string $body, string $method = 'POST', string $path = '/sync/read', ?string $protocol = Sync::PROTOCOL): ServerRequest
    {
        return new ServerRequest($method, "https://example.com{$path}?a=b", $protocol === null ? [] : ['Sync-Protocol' => $protocol], $body);
    }

    /**
     * Gives a few bytes at a time, as a socket does.
     *
     * @throws RuntimeException
     */
    private static function slow(string $body, bool $broken = false): StreamInterface
    {
        $file = Stream::create($body);
        $file->rewind();

        return new SlowStream($file, $broken);
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    private function sync(?World $world = null, Limits $limits = new Limits()): Sync
    {
        $factory = new Psr17Factory();

        return new Sync(Compiler::compile([World::class]), $this->accounts(), new Services([$world ?? new World(Stage::data())]), $factory, $factory, Stage::SECRET, marks: new Memory(), limits: $limits);
    }

    private function accounts(): Accounts
    {
        return new class implements Accounts {
            #[Override]
            public function current(ServerRequestInterface $request): ?Account
            {
                $user = $request->getHeaderLine('User');

                if ($user === 'guest') {
                    return null;
                }

                return $user === 'stranger' ? throw new Unauthenticated() : new Account($user === '' ? 'anna' : $user, $user === '' ? 'anna' : $user);
            }
        };
    }
}
