<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Unauthenticated;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Problem;
use EugeneErg\Sync\Reading\ErrorCode;
use EugeneErg\Sync\Reading\ReadError;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Sync;
use EugeneErg\Sync\Testing\Front;
use EugeneErg\Sync\Tests\World\Data;
use EugeneErg\Sync\Tests\World\Desk;
use EugeneErg\Sync\Tests\World\Memory;
use EugeneErg\Sync\Tests\World\Office;
use EugeneErg\Sync\Tests\World\Services;
use EugeneErg\Sync\Tests\World\Stage;
use EugeneErg\Sync\Tests\World\World;
use JsonException;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Random\RandomException;
use ReflectionException;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class FrontTest extends TestCase
{
    private const string LONG = 'a currency with a name long enough to be worth a link';

    private Data $data;
    private Sync $sync;

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    #[Override]
    protected function setUp(): void
    {
        $this->data = Stage::data();
        $this->sync = $this->sync('/sync');
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testGivesExactlyWhatWasSelected(): void
    {
        $front = $this->front();

        self::assertSame([
            ['$key' => '1', 'title' => 'Dune', 'author' => ['name' => 'Herbert'], 'reviews' => [['$key' => '31', 'text' => 'I read it every year.'], ['$key' => '32', 'text' => 'Too dry.'], ['$key' => '33', 'text' => 'A classic.']]],
            ['$key' => '2', 'title' => 'Dune Messiah', 'author' => ['name' => 'Herbert'], 'reviews' => [['$key' => '34', 'text' => 'Worse than the first.']]],
        ], $front->list('books', ['$key', 'title', 'author' => ['name'], 'reviews' => ['$key', 'text']], size: 2));
        self::assertSame([['title' => 'Anonymous', 'author' => null], ['title' => 'Folk tales', 'author' => null]], $front->list('books', ['title', 'author' => ['name']], ['genre' => 'poems']));
        self::assertSame(['title' => 'Dune Messiah', 'author' => ['best' => ['title' => 'Dune']]], $front->one('book', ['title', 'author' => ['best' => ['title']]], ['id' => '2']));
        self::assertNull($front->one('book', ['title'], ['id' => '404']));
        self::assertSame([], $front->list('books', ['title'], ['genre' => 'none']));
        self::assertSame([], $front->one('book', [], ['id' => '1']));
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testAHiddenFieldIsNotThere(): void
    {
        self::assertSame(['title' => 'Solaris'], $this->front()->one('book', ['title', 'cost'], ['id' => '3']));
        self::assertSame(['title' => 'Solaris', 'cost' => '2.00'], $this->front('admin')->one('book', ['title', 'cost'], ['id' => '3']));
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testTheMarksOfTheProtocolAreTakenAway(): void
    {
        self::assertSame(
            [['extra' => ['$' => 1]], ['extra' => ['$$' => [['$' => 5]]]], ['extra' => null], ['extra' => []], ['extra' => ['$' => 1, 'a' => 2]]],
            $this->front()->list('books', ['extra']),
        );

        $price = (object) ['amount' => '1.00', 'currency' => self::LONG];
        $this->data->put('book', '1', ['price' => $price]);
        $this->data->put('book', '2', ['price' => $price]);

        self::assertSame(
            [['price' => ['amount' => '1.00', 'currency' => self::LONG]], ['price' => ['amount' => '1.00', 'currency' => self::LONG]]],
            $this->front()->list('books', ['price'], size: 2),
        );
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testCreatesAndGoesOn(): void
    {
        $front = $this->front();
        $id = Front::newId();
        $done = $front->run('createBook', ['id' => $id, 'title' => 'New', 'author' => '7']);

        self::assertNull($done->result);
        self::assertSame('6', $done->key($id));

        $front->run('renameBook', ['id' => $id, 'title' => 'Newer']);

        self::assertSame(['title' => 'Newer'], $front->one('book', ['title'], ['id' => $done->key($id)]));
        self::assertSame(6, $front->run('countBooks')->result);

        $this->expectExceptionObject(new LogicException("The command has created nothing under {$id}."));
        $front->run('countBooks')->key($id);
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testOthersAreNoticedAndOwnCommandsAreNotOthers(): void
    {
        [$phone, $laptop] = [$this->front(), $this->front()];
        $phone->list('books', ['title']);
        $laptop->list('books', ['title']);

        $phone->run('renameBook', ['id' => '1', 'title' => 'By phone']);
        $phone->run('renameBook', ['id' => '2', 'title' => 'By phone']);
        $phone->run('renameBook', ['id' => '1', 'title' => 'By phone again']);

        self::assertSame('conflict', $laptop->refusal('renameBook', ['id' => '1', 'title' => 'By laptop'])->reason);

        $laptop->one('book', ['title'], ['id' => '1']);
        $laptop->run('renameBook', ['id' => '1', 'title' => 'By laptop']);

        self::assertSame(['title' => 'By laptop'], $phone->one('book', ['title'], ['id' => '1']));

        $phone->run('renameBook', ['id' => '1', 'title' => 'By phone, seen']);

        self::assertSame('conflict', $laptop->refusal('renameBook', ['id' => '1', 'title' => 'By laptop'])->reason);
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testTellsWhyItIsRefused(): void
    {
        $refusal = $this->front()->refusal('renameBook', ['id' => 'x', 'title' => 'Dune']);

        self::assertSame('invalid_args', $refusal->reason);
        self::assertSame('/id: It must be of type int.', $refusal->getMessage());
        self::assertEquals([new Violation('/id', 'type', 'It must be of type int.')], $refusal->violations);

        $this->expectExceptionObject(new LogicException("'countBooks' is done, and not refused."));
        $this->front()->refusal('countBooks');
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testAFailureIsNotARefusal(): void
    {
        $this->expectExceptionObject(new RuntimeException("'breakBook' has failed: The server failed to do this."));
        $this->front()->refusal('breakBook', ['id' => '1']);
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    public function testAReadIsRefused(): void
    {
        try {
            $this->front()->list('books', ['title'], ['genre' => 5]);
            self::fail('A genre is a word.');
        } catch (ReadError $error) {
            self::assertSame(ErrorCode::InvalidArgs, $error->error);
            self::assertSame('/genre: It must be of type string.', $error->getMessage());
            self::assertEquals([new Violation('/genre', 'type', 'It must be of type string.')], $error->violations);
        }
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws ReflectionException
     * @throws RuntimeException
     */
    public function testARequestIsRefused(): void
    {
        try {
            $this->front('stranger')->list('books', ['title']);
            self::fail('He has to sign in.');
        } catch (Problem $problem) {
            self::assertSame([401, 'unauthenticated', 'Sign in first.'], [$problem->status, $problem->problem, $problem->getMessage()]);
        }

        try {
            (new Front($this->sync('/api'), new Psr17Factory()))->list('books', ['title']);
            self::fail('It is in another place.');
        } catch (Problem $problem) {
            self::assertSame(404, $problem->status);
        }
    }

    /**
     * @throws JsonException
     * @throws RandomException
     * @throws ReflectionException
     * @throws RuntimeException
     */
    public function testAsksInAnotherPlace(): void
    {
        self::assertCount(1, (new Front($this->sync('/api'), new Psr17Factory(), path: '/api'))->list('books', ['title'], size: 1));
    }

    /**
     * @param array<mixed> $select
     *
     * @throws JsonException
     * @throws RandomException
     * @throws RuntimeException
     */
    #[DataProvider('provideAMistakeInATestIsSaidCases')]
    public function testAMistakeInATestIsSaid(string $method, string $name, array $select, string $message): void
    {
        $this->expectExceptionObject(new LogicException($message));
        $method === 'one' ? $this->front()->one($name, $select) : $this->front()->list($name, $select, ['id' => '1']);
    }

    /** @return iterable<string, array{string, string, array<mixed>, string}> */
    public static function provideAMistakeInATestIsSaidCases(): iterable
    {
        yield 'a list for one' => ['one', 'books', ['title'], "'books' gives a list, take it by list()."];

        yield 'one for a list' => ['list', 'book', ['title'], "'book' gives one record, take it by one()."];

        yield 'as the protocol has it' => ['one', 'books', ['title' => true], "Select fields by their names, and links as 'author' => ['name']."];

        yield 'a link without a name' => ['one', 'books', [['name']], "Select fields by their names, and links as 'author' => ['name']."];
    }

    /** @throws RandomException */
    private function front(string $user = 'anna'): Front
    {
        return new Front($this->sync, new Psr17Factory(), ['User' => $user]);
    }

    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    private function sync(string $path): Sync
    {
        $factory = new Psr17Factory();
        $office = new Office($this->data);
        $accounts = new class implements Accounts {
            #[Override]
            public function current(ServerRequestInterface $request): Account
            {
                $user = $request->getHeaderLine('User');

                return $user === 'stranger' ? throw new Unauthenticated() : new Account($user, $user);
            }
        };

        return new Sync(
            Compiler::compile([World::class, Desk::class]),
            $accounts,
            new Services([new World($this->data), new Desk($this->data)]),
            $factory,
            $factory,
            Stage::SECRET,
            work: $office,
            marks: new Memory(),
            journal: $office,
            path: $path,
        );
    }
}
