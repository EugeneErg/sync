<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Commands\Failed;
use EugeneErg\Sync\Commands\Files;
use EugeneErg\Sync\Commands\Rejected;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\Documentation;
use EugeneErg\Sync\Schema\FileArgument;
use EugeneErg\Sync\Schema\FileArguments;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\Sync;
use EugeneErg\Sync\Testing\Front;
use EugeneErg\Sync\Tests\Album\AddPhoto;
use EugeneErg\Sync\Tests\Album\Album;
use EugeneErg\Sync\Tests\Album\Keyed;
use EugeneErg\Sync\Tests\Album\Looped;
use EugeneErg\Sync\Tests\Album\Named;
use EugeneErg\Sync\Tests\Album\Numbered;
use EugeneErg\Sync\Tests\Album\Wrapped;
use EugeneErg\Sync\Tests\World\Office;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\Stage;
use JsonException;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Random\RandomException;
use ReflectionException;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class FilesTest extends TestCase
{
    private const string CAT = 'file_AAAAAAAAAAAAAAAAAAAA_a';
    private const string DOG = 'file_AAAAAAAAAAAAAAAAAAAA-b';

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws ReflectionException
     * @throws RuntimeException
     */
    public function testACommandGetsTheFileOfTheProject(): void
    {
        $album = new Album();
        $album->files = ['anna ' . self::CAT => 'photo 1', 'anna ' . self::DOG => 'photo 2'];
        $front = self::front($album);
        $front->run('addPhoto', ['photo' => self::CAT]);
        $front->run('addPhoto', ['photo' => self::DOG, 'others' => [self::CAT], 'cover' => null]);

        $front->run('addPhoto', ['photo' => self::DOG, 'cover' => self::CAT]);

        self::assertEquals([new AddPhoto('photo 1'), new AddPhoto('photo 2', ['photo 1']), new AddPhoto('photo 2', null, 'photo 1')], $album->added);
    }

    /**
     * @throws Failed
     * @throws ReflectionException
     * @throws Rejected
     */
    public function testWhereNobodyFindsFilesThereAreNone(): void
    {
        $command = Compiler::compile([Album::class])->commands['addPhoto'] ?? null;
        self::assertNotNull($command);

        $this->expectExceptionObject(new Failed('file_missing', 'The file ' . self::CAT . ' is not here: bring it first.'));
        (new Files(null))->real($command, ['photo' => self::CAT], 'anna');
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws ReflectionException
     */
    public function testWithoutTheFileTheCommandWaits(): void
    {
        $album = new Album();
        $album->files = ['boris ' . self::CAT => 'of another', 'anna ' . self::DOG => 'photo'];

        foreach ([['photo' => self::CAT], ['photo' => self::DOG, 'others' => [self::CAT]]] as $arguments) {
            try {
                self::front($album)->run('addPhoto', $arguments);
                self::fail('It is done without the file.');
            } catch (RuntimeException $failure) {
                self::assertNotInstanceOf(Rejected::class, $failure);
                self::assertSame("'addPhoto' has failed: The file " . self::CAT . ' is not here: bring it first.', $failure->getMessage());
            }
        }

        self::assertSame([], $album->added);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws JsonException
     * @throws RandomException
     * @throws ReflectionException
     * @throws RuntimeException
     */
    #[DataProvider('provideAnotherNameIsRefusedCases')]
    public function testAnotherNameIsRefused(string $pointer, array $arguments): void
    {
        $album = new Album();
        $album->files = ['anna ' . self::CAT => 'photo 1', 'anna ' . self::DOG => 'photo 2'];
        $refusal = self::front($album)->refusal('addPhoto', $arguments);

        self::assertSame('invalid_args', $refusal->reason);
        self::assertSame($pointer, $refusal->violations[0]->pointer ?? null);
        self::assertSame([], $album->added);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function provideAnotherNameIsRefusedCases(): iterable
    {
        yield 'a word' => ['/photo', ['photo' => 'photo 1']];

        yield 'something before' => ['/photo', ['photo' => '-' . self::CAT]];

        yield 'something after' => ['/photo', ['photo' => self::CAT . "\n"]];

        yield 'longer' => ['/photo', ['photo' => self::CAT . 'a']];

        yield 'a number' => ['/photo', ['photo' => 1]];

        yield 'in a list' => ['/others/1', ['photo' => self::CAT, 'others' => [self::DOG, 'dog']]];

        yield 'one file twice' => ['/others/0', ['photo' => self::CAT, 'others' => [self::CAT]]];

        yield 'one instead of a list' => ['/others', ['photo' => self::CAT, 'others' => self::DOG]];

        yield 'a list instead of one' => ['/photo', ['photo' => [self::CAT]]];

        yield 'nothing' => ['/photo', []];
    }

    /**
     * @throws ReflectionException
     */
    public function testTheSchemaTellsOfTheFiles(): void
    {
        $arguments = Documentation::of(Compiler::compile([Album::class]))->commands['addPhoto']->arguments ?? null;

        self::assertNotNull($arguments);
        self::assertSame(['photo', 'others', 'cover'], $arguments->files);
        self::assertSame('{"photo":{"type":"string","description":"what was taken"},"others":{"type":["array","null"],"items":{"type":"string"},"description":"the same from the other sides"},"cover":{"type":["string","null"]}}', json_encode($arguments->schema?->data->properties ?? null));
    }

    /**
     * @param class-string $class
     *
     * @throws ReflectionException
     */
    #[DataProvider('provideAFileStandsWhereItIsSeenCases')]
    public function testAFileStandsWhereItIsSeen(string $class, string $message): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessage($message);
        FileArguments::of($class);
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function provideAFileStandsWhereItIsSeenCases(): iterable
    {
        yield 'inside of another' => [Wrapped::class, AddPhoto::class . '::$photo: the files of a command stand among its own arguments'];

        yield 'not a string' => [Numbered::class, Numbered::class . '::$photo: a #[File] is a string or an array of them'];

        yield 'a key too' => [Keyed::class, 'not the key of a record'];

        yield 'a new key too' => [Named::class, 'not the key of a record'];
    }

    /**
     * @throws ReflectionException
     */
    public function testFilesAreFound(): void
    {
        self::assertEquals([new FileArgument('photo'), new FileArgument('others', true), new FileArgument('cover')], FileArguments::of(AddPhoto::class));
        self::assertSame([], FileArguments::of(Looped::class));
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testNobodyFindsTheFiles(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The command 'addPhoto' takes a file, and there are no Files to find it.");
        self::sync(new Album(), isFound: false);
    }

    /**
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testATestBringsAFile(): void
    {
        $site = new class implements RequestHandlerInterface {
            public int $status = 201;
            public ?ServerRequestInterface $asked = null;

            #[Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->asked = $request;

                return new Response($this->status, body: 'no');
            }
        };
        $front = new Front($site, new Psr17Factory(), ['Authorization' => 'anna']);
        $name = $front->file('meow');

        self::assertMatchesRegularExpression('/^file_[\w-]{22}$/D', $name);
        self::assertSame(['POST', '/files', 'meow'], [$site->asked?->getMethod(), $site->asked?->getUri()->getPath(), (string) $site->asked?->getBody()]);
        self::assertSame(['anna', 'application/offset+octet-stream', '1.0.0', '4', 'name ' . base64_encode($name)], array_map(static fn(string $header): ?string => $site->asked?->getHeaderLine($header), ['Authorization', 'Content-Type', 'Tus-Resumable', 'Upload-Length', 'Upload-Metadata']));

        $site->status = 413;
        $this->expectExceptionMessage('The file is not taken: 413 no');
        $front->file('meow', '/photos');
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws ReflectionException
     */
    private static function front(Album $album): Front
    {
        return new Front(self::sync($album), new Psr17Factory());
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    private static function sync(Album $album, bool $isFound = true): Sync
    {
        $factory = new Psr17Factory();
        $office = new Office(Stage::data());

        return new Sync(Compiler::compile([Album::class]), new readonly class implements Accounts {
            #[Override]
            public function current(ServerRequestInterface $request): Account
            {
                return new Account('anna');
            }
        }, new Services([$album]), $factory, $factory, 'a secret of the tests', work: $office, journal: $office, files: $isFound ? $album : null);
    }
}
