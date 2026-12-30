<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use Closure;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\Instances;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Schema\Method;
use EugeneErg\Sync\Schema\Parameter;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Throwable;

/**
 * Calls the methods of the project; whatever they throw becomes an error of the portions which need them.
 *
 * @internal
 */
final readonly class Calls
{
    private Rights $rights;

    public function __construct(
        private Instances $instances,
        private Hydrator $hydrator,
        private ?UnitOfWork $work,
        private LoggerInterface $logger,
        private bool $debug,
    ) {
        $this->rights = new Rights($instances);
    }

    /**
     * @param bool                 $keyed     whether the keys of the result tell anything
     * @param array<string, mixed> $arguments
     * @param list<int|string>     $keys
     *
     * @throws ReadError
     */
    public function call(Method $method, ?Account $account, Selection $selection, bool $keyed, array $arguments = [], array $keys = [], ?Page $page = null): Given
    {
        $check = fn() => $this->rights->check($method->access, $account, "{$method->service}::{$method->name}");
        $method->access->right === null ? $this->guard($check) : $this->attempt($check); // a right may ask the storage
        $context = new Context($account);
        $hydrated = $this->hydrate($method, $arguments);
        $given = array_map(static fn(Parameter $parameter): mixed => match ($parameter) {
            Parameter::Keys => $keys,
            Parameter::Arguments => $hydrated,
            Parameter::Page => $page,
            Parameter::Selection => $selection,
            Parameter::Context => $context,
        }, $method->parameters);
        $result = $this->attempt(function () use ($method, $given, $keyed): mixed {
            $result = (new ReflectionMethod($method->service, $method->name))->invokeArgs($this->instances->get($method->service), $given);

            return is_iterable($result) ? iterator_to_array($result, $keyed) : $result; // a generator works here, inside the savepoint
        });

        return new Given($result, $context->topics());
    }

    /**
     * Guards what may ask the storage: its error must not spoil the snapshot of the others.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     *
     * @throws ReadError
     */
    public function attempt(Closure $work): mixed
    {
        return $this->guard(fn(): mixed => $this->work === null ? $work() : $this->work->attempt($work));
    }

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     *
     * @throws ReadError
     */
    public function guard(Closure $work): mixed
    {
        try {
            return $work();
        } catch (ReadError $error) {
            throw $error;
        } catch (Denied $denied) {
            $this->logger->info('sync: a reading was denied: ' . $denied->getMessage(), ['exception' => $denied]);

            throw new ReadError(ErrorCode::Denied, $this->debug ? $denied->getMessage() : 'This is not for you to read.');
        } catch (Throwable $failure) {
            $this->logger->error('sync: a reading failed: ' . $failure->getMessage(), ['exception' => $failure]);

            throw new ReadError(ErrorCode::Internal, $this->debug ? $failure->getMessage() : 'The server failed to read this.');
        }
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws ReadError
     */
    private function hydrate(Method $method, array $arguments): ?object
    {
        if ($method->arguments === null) {
            return $arguments === [] ? null : throw new ReadError(ErrorCode::InvalidArgs, 'This takes no args.');
        }

        $class = $method->arguments;

        return $this->attempt(function () use ($class, $arguments): object {
            try {
                return $this->hydrator->hydrate($class, $arguments);
            } catch (InvalidArguments $invalid) {
                throw new ReadError(ErrorCode::InvalidArgs, $invalid->getMessage(), $invalid->violations);
            }
        });
    }
}
