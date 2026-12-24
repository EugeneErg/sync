<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Schema\KeyArguments;
use Override;
use ReflectionException;

/**
 * Makes the keys of records what they are in PHP before the hydrator of the project sees them: over the network each is
 * a string.
 *
 * @internal
 */
final readonly class KeyedHydrator implements Hydrator
{
    public function __construct(private Hydrator $hydrator) {}

    /**
     * @throws InvalidArguments
     * @throws ReflectionException
     */
    #[Override]
    public function hydrate(string $class, array $data): object
    {
        $wrong = [];
        $told = [];

        foreach (KeyArguments::of($class) as $key) {
            $given = $data[$key->name] ?? null;

            if ($given === null || $key->isList !== \is_array($given)) {
                continue; // whether it may be so is for the hydrator to say
            }

            $keys = [];

            foreach (\is_array($given) ? $given : [$given] as $index => $one) {
                $made = $key->isInt ? self::number($one) : $one;

                if ($made === null || ($key->isList && !$key->isInt && !\is_string($made))) {
                    $wrong[] = new Violation("/{$key->name}" . ($key->isList ? "/{$index}" : ''), 'type', 'It must be of type ' . ($key->isInt ? 'int.' : 'string.'));
                    $told[$key->name] = $key->name;
                }

                // @infection-ignore-all any number would do: the hydrator goes on, and all that is wrong is told at once
                $keys[] = $made ?? 0;
            }

            $data[$key->name] = $key->isList ? $keys : array_pop($keys);
        }

        try {
            $object = $this->hydrator->hydrate($class, $data);
        } catch (InvalidArguments $exception) {
            throw new InvalidArguments([...$wrong, ...array_filter(
                $exception->violations,
                static fn(Violation $violation): bool => !isset($told[explode('/', $violation->pointer)[1] ?? '']),
            )]);
        }

        return $wrong === [] ? $object : throw new InvalidArguments($wrong);
    }

    /** The number of a key is written in one way only. */
    private static function number(mixed $value): ?int
    {
        return \is_string($value) && (string) (int) $value === $value ? (int) $value : null;
    }
}
