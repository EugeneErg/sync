<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use EugeneErg\Sync\Attributes\File;
use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;

/**
 * Finds the files among the arguments of a command.
 *
 * @internal
 */
final class FileArguments
{
    /**
     * @param class-string                      $class
     * @param array<class-string, class-string> $around the classes it is inside of: they may hold one another
     *
     * @return list<FileArgument>
     *
     * @throws ReflectionException
     */
    public static function of(string $class, array $around = []): array
    {
        $files = [];

        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : '';

            if ($parameter->getAttributes(File::class) !== []) {
                if ($around !== []) {
                    throw new InvalidSchema("{$class}::\${$parameter->name}: the files of a command stand among its own arguments, not inside another object.");
                }

                if (!\in_array($name, ['string', 'array'], true) || $parameter->getAttributes(KeyOf::class) !== [] || $parameter->getAttributes(NewKey::class) !== []) {
                    throw new InvalidSchema("{$class}::\${$parameter->name}: a #[File] is a string or an array of them, and not the key of a record.");
                }

                $files[] = new FileArgument($parameter->name, $name === 'array');
            } elseif (class_exists($name) && $name !== $class && !isset($around[$name])) {
                self::of($name, [...$around, $class => $class]);
            }
        }

        return $files;
    }
}
