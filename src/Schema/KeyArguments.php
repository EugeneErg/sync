<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;

/**
 * Finds the keys of records among the arguments of a command.
 *
 * @internal
 */
final class KeyArguments
{
    /**
     * @param class-string                      $class
     * @param array<class-string, class-string> $around the classes it is inside of: they may hold one another
     *
     * @return list<KeyArgument>
     *
     * @throws ReflectionException
     */
    public static function of(string $class, array $around = []): array
    {
        $keys = [];

        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $place = "{$class}::\${$parameter->name}";
            $type = $parameter->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : '';
            $old = ($parameter->getAttributes(KeyOf::class)[0] ?? null)?->newInstance();
            $new = ($parameter->getAttributes(NewKey::class)[0] ?? null)?->newInstance();

            if ($around !== [] && ($old !== null || $new !== null)) {
                throw new InvalidSchema("{$place}: the keys of a command stand among its own arguments, not inside another object.");
            }

            if ($new !== null) {
                if ($old !== null || $name !== 'string') {
                    throw new InvalidSchema("{$place}: a #[NewKey] is a string and is not a #[KeyOf].");
                }

                $keys[] = new KeyArgument($parameter->name, $new->class, $new->fromClient ? KeyRole::Created : KeyRole::Named);
            } elseif ($old !== null) {
                $keys[] = new KeyArgument($parameter->name, $old->class, $old->reference ? KeyRole::Mentioned : KeyRole::Changed, $name === 'int' || ($name === 'array' && self::isInt($old->class)), $name === 'array');
            } elseif (class_exists($name) && $name !== $class && !isset($around[$name])) {
                self::of($name, [...$around, $class => $class]);
            }
        }

        return $keys;
    }

    /**
     * Whether the key of the record is an integer.
     *
     * @param class-string $class
     *
     * @throws ReflectionException
     */
    private static function isInt(string $class): bool
    {
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            if ($property->getAttributes(Key::class) !== []) {
                return (string) $property->getType() === 'int';
            }
        }

        return false;
    }
}
