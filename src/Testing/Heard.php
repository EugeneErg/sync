<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Testing;

use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Signals;
use EugeneErg\Sync\Topics;
use Override;
use Psr\Log\NullLogger;

/**
 * Remembers the signals instead of sending them, for the tests of an application:
 *
 *     $heard = new Heard(new Topics($secret));
 *     (new Import($books, $heard->signals()))->run();
 *     self::assertSame(1, $heard->times('books'));
 */
final class Heard implements SignalSender
{
    /** @var array<string, int> */
    private array $times = [];

    /** @param Topics $topics with the secret of the application, when its commands are to be heard too */
    public function __construct(private readonly Topics $topics) {}

    /** What the application takes instead of its own. */
    public function signals(): Signals
    {
        return new Signals($this->topics, new NullLogger(), $this);
    }

    /** @param string $topic the name, as in Context::follow() */
    public function times(string $topic): int
    {
        return $this->times[$this->topics->hash($topic)] ?? 0;
    }

    #[Override]
    public function send(array $topics): void
    {
        foreach ($topics as $topic) {
            $this->times[$topic] = ($this->times[$topic] ?? 0) + 1;
        }
    }
}
