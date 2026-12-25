<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use EugeneErg\Sync\Contracts\SignalSender;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tells everybody who listens that something has changed, by every channel there is. Who listens, how many of them and
 * by what, the one who tells does not know:
 *
 *     $signals->changed("book:{$id}");
 *
 * A channel that has failed is told to the log and hinders nobody: a lost signal is harmless.
 */
final readonly class Signals implements SignalSender
{
    /** @var array<SignalSender> */
    private array $channels;

    /** @param Topics $topics with the same secret as the readings have */
    public function __construct(private Topics $topics, private LoggerInterface $logger, SignalSender ...$channels)
    {
        $this->channels = $channels;
    }

    /**
     * For what is changed outside of a command: by a job, by cron, by an address of its own. A command says it by its
     * context.
     *
     * Call it when the change can be seen already, after the transaction: who hears it reads at once.
     *
     * @param string ...$topics the names, as in Context::follow()
     */
    public function changed(string ...$topics): void
    {
        $hashes = $this->topics->hashes(array_unique($topics));

        if ($hashes !== []) {
            $this->send($hashes);
        }
    }

    #[Override]
    public function send(array $topics): void
    {
        foreach ($this->channels as $channel) {
            try {
                $channel->send($topics);
            } catch (Throwable $failure) {
                $this->logger->error('sync: a signal was not sent: ' . $failure->getMessage(), ['exception' => $failure]);
            }
        }
    }
}
