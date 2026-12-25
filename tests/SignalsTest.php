<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Signals;
use EugeneErg\Sync\Testing\Heard;
use EugeneErg\Sync\Tests\World\Bell;
use EugeneErg\Sync\Topics;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class SignalsTest extends TestCase
{
    public function testAChangeIsToldByEveryChannel(): void
    {
        $topics = new Topics('a secret of the tests');
        [$one, $broken, $another] = [new Bell(), new Bell(), new Bell()];
        $broken->broken = true;
        $log = new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<mixed>}> */
            public array $written = [];

            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->written[] = [$level, (string) $message, $context];
            }
        };
        $signals = new Signals($topics, $log, $one, $broken, $another);
        $signals->changed('book:1', 'books', 'book:1');

        $hashes = $topics->hashes(['books', 'book:1']);
        self::assertSame([$hashes], $one->rung);
        self::assertSame([$hashes], $another->rung);
        self::assertSame(['error', 'sync: a signal was not sent: no connection'], \array_slice($log->written[0] ?? [], 0, 2));
        self::assertInstanceOf(LogicException::class, $log->written[0][2]['exception'] ?? null);

        $signals->changed();
        self::assertCount(1, $one->rung);
    }

    public function testATestHearsWhatHasChanged(): void
    {
        $heard = new Heard(new Topics('a secret of the tests'));
        self::assertSame(0, $heard->times('books'));

        $signals = $heard->signals();
        $signals->changed('books', 'book:1');
        $signals->changed('books');

        self::assertSame([2, 1, 0], [$heard->times('books'), $heard->times('book:1'), $heard->times('book:2')]);
    }
}
