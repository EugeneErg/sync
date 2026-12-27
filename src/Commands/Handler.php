<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\Instances;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Reading\Denied;
use EugeneErg\Sync\Reading\ErrorCode;
use EugeneErg\Sync\Reading\ReadError;
use EugeneErg\Sync\Reading\Rights;
use EugeneErg\Sync\Reading\Record;
use EugeneErg\Sync\Reading\Values;
use EugeneErg\Sync\Schema\CommandMethod;
use EugeneErg\Sync\Schema\KeyRole;
use EugeneErg\Sync\Schema\Schema;
use EugeneErg\Sync\Topics;
use JsonException;
use LogicException;
use Psr\Log\LoggerInterface;
use ReflectionException;
use ReflectionMethod;

/** Does one command: once, whole, and with its outcome written down. */
final readonly class Handler
{
    private Rights $rights;

    public function __construct(
        private Schema $schema,
        private Instances $instances,
        private Hydrator $hydrator,
        private UnitOfWork $work,
        private Journal $journal,
        private Keys $keys,
        private Versions $versions,
        private Topics $topics,
        private LoggerInterface $logger,
        private bool $debug,
        private Files $files = new Files(null),
    ) {
        $this->rights = new Rights($instances);
    }

    /**
     * Must be called inside an atomic work. It may be called again, so it keeps nothing between the calls.
     *
     * @throws Failed
     * @throws JsonException
     * @throws ReadError
     * @throws ReflectionException
     */
    public function perform(Asked $asked, Account $account, string $client): Performed
    {
        $id = new CommandId($account->id, $client, $asked->seq);
        $known = $this->journal->begin($id);

        if ($known !== null) {
            return new Performed($known->hash === $asked->hash
                ? Outcome::of($known)->numbered($asked->seq)
                : self::rejected(new Rejected('seq_reused', "Another command was already sent under the number {$asked->seq}."))->numbered($asked->seq));
        }

        $method = $this->schema->commands[$asked->name] ?? null;
        $new = $method === null ? [] : self::named($method, $asked);
        $context = new Context($account, $id, array_keys($new));

        try {
            $outcome = $this->work->attempt(fn(): Outcome => $this->handle($method, $asked, $account, $client, $context));
            $ids = $context->ids();
            $topics = $context->topics();
            $afterwards = $context->works();
        } catch (Rejected $rejected) {
            $outcome = self::rejected($rejected);
            [$ids, $topics, $afterwards] = [[], [], []];
        } catch (Denied|ReadError $denied) {
            if ($denied instanceof ReadError && $denied->error !== ErrorCode::Denied) {
                throw $denied;
            }

            $this->logger->info('sync: a command was denied: ' . $denied->getMessage(), ['exception' => $denied]);
            $outcome = self::rejected(new Rejected('denied', 'This is not for you to do.'));
            [$ids, $topics, $afterwards] = [[], [], []];
        }

        foreach ($new as $tempId => $class) {
            if ($this->journal->tempId($account->id, $client, $tempId) === null) {
                $this->journal->remember($account->id, $client, new TempId($this->schema->type($class)->name, $tempId, $ids[$tempId] ?? null));
            }
        }

        $this->journal->finish($id, $outcome->entry($asked->hash));

        return new Performed($outcome->numbered($asked->seq), [...$this->topics->hashes($topics), $this->topics->own($account->id, $client)], $afterwards);
    }

    /**
     * @throws Denied
     * @throws Failed
     * @throws JsonException
     * @throws ReadError
     * @throws ReflectionException
     * @throws Rejected
     */
    private function handle(?CommandMethod $method, Asked $asked, Account $account, string $client, Context $context): Outcome
    {
        if ($method === null) {
            throw new Rejected('unknown_command', "There is no command '{$asked->name}'.");
        }

        $this->rights->check($method->access, $account, "{$method->service}::{$method->method}");
        $arguments = $this->files->real($method, $this->keys->real($method, $asked, $account->id, $client), $account->id);
        $hydrated = $this->hydrate($method, $arguments);
        $changed = $this->changed($method, $arguments);
        $before = $this->versions->now($changed, $account);

        if (!$method->anyVersion) {
            $this->compare($asked, $before, $account->id, $client);
        }

        $result = $this->invoke($method, $hydrated, $context);
        $this->check($method, $context);
        $created = $context->ids();

        foreach (self::named($method, $asked) as $tempId => $class) {
            $changed[$class][] = $created[$tempId] ?? throw new LogicException("{$method->service}::{$method->method}() has not told Context::created() the real id of {$tempId}.");
        }

        $versions = [];

        foreach ($this->versions->now($changed, $account) as $id => $after) {
            $versions[$id] = [$before[$id] ?? null, $after];
        }

        return new Outcome((object) [
            'status' => 'done',
            'ids' => (object) $created,
            'result' => $method->result === null ? null : Values::plain(Values::of($method->result, $result, "{$method->service}::{$method->method}()")),
            'topics' => $this->topics->hashes($context->topics()),
        ], $versions);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws Rejected
     */
    private function hydrate(CommandMethod $method, array $arguments): ?object
    {
        if ($method->arguments === null) {
            return $arguments === [] ? null : throw new Rejected('invalid_args', 'This takes no args.');
        }

        try {
            return $this->hydrator->hydrate($method->arguments, $arguments);
        } catch (InvalidArguments $invalid) {
            throw new Rejected('invalid_args', $invalid->getMessage(), $invalid->violations);
        }
    }

    /**
     * The records the command changes or creates with a key of the client.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<class-string, list<string>>
     */
    private function changed(CommandMethod $method, array $arguments): array
    {
        $changed = [];

        foreach ($method->keys as $key) {
            if ($key->role === KeyRole::Changed || $key->role === KeyRole::Created) {
                $given = $arguments[$key->name] ?? null;

                foreach (\is_array($given) ? $given : [$given] as $one) {
                    if (\is_string($one)) {
                        $changed[$key->class][] = $one;
                    }
                }
            }
        }

        return $changed;
    }

    /**
     * @param array<string, null|string> $now
     *
     * @throws Rejected
     */
    private function compare(Asked $asked, array $now, string $account, string $client): void
    {
        foreach ($asked->seen as $seen) {
            $id = Record::id($seen->type, $this->keys->known($seen->key, $account, $client));

            if (\array_key_exists($id, $now) && $this->versions->isStale($seen, $id, $now[$id], $account, $client)) {
                throw new Rejected('conflict', "'{$seen->type}' {$seen->key} has been changed or removed since you saw it.");
            }
        }
    }

    /**
     * @throws Denied
     * @throws ReflectionException
     * @throws Rejected
     */
    private function invoke(CommandMethod $method, ?object $arguments, Context $context): mixed
    {
        $given = array_map(static fn(bool $isArguments): ?object => $isArguments ? $arguments : $context, $method->parameters);

        return (new ReflectionMethod($method->service, $method->method))->invokeArgs($this->instances->get($method->service), $given);
    }

    private function check(CommandMethod $method, Context $context): void
    {
        if (!$context->isTold()) {
            $message = "{$method->service}::{$method->method}() has called neither Context::changed() nor Context::nothingChanged(): the others will not know to read again.";

            if ($this->debug) {
                throw new LogicException($message);
            }

            $this->logger->warning('sync: ' . $message);
        }
    }

    /** @return array<string, class-string> the classes of the records the command creates by their temporary ids */
    private static function named(CommandMethod $method, Asked $asked): array
    {
        $named = [];

        foreach ($method->keys as $key) {
            $given = $asked->arguments[$key->name] ?? null;

            if ($key->role === KeyRole::Named && TempId::is($given)) {
                $named[$given] = $key->class;
            }
        }

        return $named;
    }

    private static function rejected(Rejected $rejected): Outcome
    {
        $error = ['code' => $rejected->reason, 'detail' => $rejected->getMessage()];

        return new Outcome((object) ['status' => 'rejected', 'error' => $rejected->violations === [] ? $error : [...$error, 'errors' => $rejected->violations]]);
    }
}
