<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Reading\ReadError;
use Psr\Log\LoggerInterface;
use stdClass;
use Throwable;

/**
 * Does the commands of one request in their order. One which has failed holds back only the linked ones.
 *
 * @internal
 */
final readonly class Runner
{
    public function __construct(
        private Handler $handler,
        private Keys $keys,
        private UnitOfWork $work,
        private ?SignalSender $signals,
        private LoggerInterface $logger,
        private Limits $limits,
        private bool $debug,
    ) {}

    /**
     * @return array{outcomes: list<array<string, mixed>>, failed: list<array<string, mixed>>}
     *
     * @throws Malformed
     */
    public function run(stdClass $request, Account $account): array
    {
        $client = Client::of($request);
        $outcomes = [];
        $failed = [];
        $held = [];

        foreach ($this->asked($request) as $asked) {
            $touched = $held === [] ? [] : $this->keys->touched($asked, $account->id, $client);

            foreach ($held as $earlier) {
                if (Keys::linked($earlier, $touched)) {
                    $held[] = $touched;

                    continue 2;
                }
            }

            try {
                $performed = $this->work->atomic(fn(): Performed => $this->handler->perform($asked, $account, $client));
            } catch (Throwable $failure) {
                $held[] = $this->keys->touched($asked, $account->id, $client);
                $failed[] = ['seq' => $asked->seq, 'error' => $this->error($failure)];

                continue;
            }

            $outcomes[] = $performed->outcome;
            $this->finish($performed);
        }

        return ['outcomes' => $outcomes, 'failed' => $failed];
    }

    /**
     * @return list<Asked>
     *
     * @throws Malformed
     */
    private function asked(stdClass $request): array
    {
        $commands = $request->commands ?? null;

        if (!\is_array($commands)) {
            throw new Malformed('commands must be a list.');
        }

        if (\count($commands) > $this->limits->commands) {
            throw new Malformed("A request holds at most {$this->limits->commands} commands.");
        }

        $asked = [];
        $previous = null;

        foreach ($commands as $command) {
            $one = Asked::of($command);

            if ($previous !== null && $one->seq <= $previous->seq) {
                throw new Malformed('The commands must go by their numbers.');
            }

            $asked[] = $previous = $one;
        }

        return $asked;
    }

    /** The command has ended already, so whatever fails here changes nothing for the client. */
    private function finish(Performed $performed): void
    {
        $works = $performed->afterwards;

        if ($this->signals !== null && $performed->topics !== []) {
            $works[] = fn() => $this->signals->send($performed->topics);
        }

        foreach ($works as $work) {
            try {
                $work();
            } catch (Throwable $failure) {
                $this->logger->error('sync: a work after a command failed: ' . $failure->getMessage(), ['exception' => $failure]);
            }
        }
    }

    /** @return array{code: string, detail: string} */
    private function error(Throwable $failure): array
    {
        if ($failure instanceof Failed) {
            return ['code' => $failure->reason, 'detail' => $failure->getMessage()];
        }

        if (!$failure instanceof ReadError) { // that one is in the log already
            $this->logger->error('sync: a command failed: ' . $failure->getMessage(), ['exception' => $failure]);
        }

        return ['code' => 'internal', 'detail' => $this->debug ? $failure->getMessage() : 'The server failed to do this.'];
    }
}
