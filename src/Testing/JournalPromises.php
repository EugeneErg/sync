<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Testing;

use DomainException;
use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\TempId;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\UnitOfWork;
use Throwable;

/**
 * The promises of a UnitOfWork and a Journal, for a PHPUnit test of any implementation. Every test begins with an
 * empty journal and without data.
 *
 * It does not check what two processes do at the same moment: an implementation must try that by itself.
 */
trait JournalPromises
{
    public function testAFinishedCommandIsFoundAsItWas(): void
    {
        $id = new CommandId('anna', 'phone', 5);
        $entry = new Entry('hash', "{\"a\":\"\u{44F}\\u0000 '\\\"\"}");

        $this->work()->atomic(function () use ($id, $entry): void {
            self::assertNull($this->journal()->begin($id));
            $this->journal()->finish($id, $entry);
        });

        self::assertEquals($entry, $this->journal()->find($id));
        self::assertEquals($entry, $this->work()->atomic(fn(): ?Entry => $this->journal()->begin($id)));

        foreach ([new CommandId('boris', 'phone', 5), new CommandId('anna', 'laptop', 5), new CommandId('anna', 'phone', 6)] as $other) {
            self::assertNull($this->journal()->find($other));
            self::assertNull($this->work()->atomic(fn(): ?Entry => $this->journal()->begin($other)));
        }
    }

    /** @throws Throwable */
    public function testAFailedWorkLeavesNoTrace(): void
    {
        $id = new CommandId('anna', 'phone', 1);

        try {
            $this->work()->atomic(function () use ($id): never {
                $this->journal()->begin($id);
                $this->write('lost');
                $this->journal()->remember('anna', 'phone', new TempId('book', 'tmp_1', '5'));
                $this->journal()->finish($id, new Entry('hash', '{}'));

                throw new DomainException('stop');
            });
        } catch (DomainException $exception) {
            self::assertSame('stop', $exception->getMessage());
        }

        self::assertSame([], $this->written());
        self::assertNull($this->journal()->find($id));
        self::assertNull($this->journal()->tempId('anna', 'phone', 'tmp_1'));
        self::assertSame([], $this->finished(0));
        self::assertNull($this->work()->atomic(fn(): ?Entry => $this->journal()->begin($id)), 'the number is free again');
    }

    public function testAFailedPartLeavesTheRest(): void
    {
        $id = new CommandId('anna', 'phone', 1);
        $given = $this->work()->atomic(function () use ($id): string {
            $this->journal()->begin($id);
            $this->write('before');

            try {
                $this->work()->attempt(function (): never {
                    $this->write('inside');

                    throw new DomainException('stop');
                });
            } catch (DomainException) {
                self::assertSame(['before'], $this->written());
            }

            $this->journal()->finish($id, new Entry('hash', '{}'));

            return $this->work()->attempt(function (): string {
                $this->write('after');

                return 'given';
            });
        });

        self::assertSame('given', $given);
        self::assertSame(['before', 'after'], $this->written());
        self::assertNotNull($this->journal()->find($id));
    }

    public function testASnapshotGivesWhatWasRead(): void
    {
        $this->work()->atomic(fn() => $this->write('one'));

        self::assertSame(['one'], $this->work()->snapshot(function (): array {
            try {
                $this->work()->attempt(static fn(): never => throw new DomainException('stop'));
            } catch (DomainException) {
                // the reading goes on
            }

            return $this->work()->attempt(fn(): array => $this->written());
        }));
    }

    public function testTheOutcomesOfOneClient(): void
    {
        foreach ([1, 2, 3, 10] as $seq) {
            $this->finish(new CommandId('anna', 'phone', $seq), "a{$seq}");
        }

        $this->finish(new CommandId('anna', 'laptop', 4), 'other client');
        $this->finish(new CommandId('boris', 'phone', 5), 'other user');

        self::assertSame([1 => 'a1', 2 => 'a2', 3 => 'a3', 10 => 'a10'], $this->finished(0));
        self::assertSame([10 => 'a10'], $this->finished(3));
        self::assertSame([1 => 'a1', 3 => 'a3', 10 => 'a10'], $this->finished(3, [1, 3, 7]));
        self::assertSame([2 => 'a2'], $this->finished(10, [2]));
        self::assertSame([], $this->finished(10));
    }

    public function testTemporaryIds(): void
    {
        $known = new TempId('book', 'tmp_aZ', '57');
        $rejected = new TempId('book', 'tmp_az', null);
        $this->work()->atomic(function () use ($known, $rejected): void {
            $this->journal()->remember('anna', 'phone', $known);
            $this->journal()->remember('anna', 'phone', $rejected);
            self::assertEquals($known, $this->journal()->tempId('anna', 'phone', 'tmp_aZ'), 'the next step of the work knows it already');
        });

        self::assertEquals($known, $this->journal()->tempId('anna', 'phone', 'tmp_aZ'));
        self::assertEquals($rejected, $this->journal()->tempId('anna', 'phone', 'tmp_az'));
        self::assertNull($this->journal()->tempId('anna', 'laptop', 'tmp_aZ'));
        self::assertNull($this->journal()->tempId('boris', 'phone', 'tmp_aZ'));
    }

    abstract protected function work(): UnitOfWork;

    abstract protected function journal(): Journal;

    /** Adds the text to some data of a project, kept by the same UnitOfWork. */
    abstract protected function write(string $text): void;

    /** @return list<string> the texts, in the order they were added */
    abstract protected function written(): array;

    private function finish(CommandId $id, string $content): void
    {
        $this->work()->atomic(function () use ($id, $content): void {
            $this->journal()->begin($id);
            $this->journal()->finish($id, new Entry('hash', $content));
        });
    }

    /**
     * @param list<int> $waiting
     *
     * @return array<int, string>
     */
    private function finished(int $since, array $waiting = []): array
    {
        $contents = [];

        foreach ($this->journal()->finished('anna', 'phone', $since, $waiting) as $seq => $entry) {
            self::assertArrayNotHasKey($seq, $contents);
            $contents[$seq] = $entry->content;
        }

        ksort($contents);

        return $contents;
    }
}
