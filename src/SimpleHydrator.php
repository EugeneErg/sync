<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use BackedEnum;
use DateTimeImmutable;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Contracts\Describer;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\InvalidArguments;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Schema\Rules;
use EugeneErg\SyncSchema\JsonSchema;
use LogicException;
use Override;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use ReflectionParameter;
use stdClass;

/**
 * Builds an object of arguments from the types of its constructor: scalars, dates, enums, arrays and nested classes.
 * It converts nothing but keys; rules beyond types belong to a hydrator of the project.
 */
final class SimpleHydrator implements Describer, Hydrator
{
    private const array TYPES = ['string' => 'string', 'int' => 'integer', 'float' => 'number', 'bool' => 'boolean', 'array' => 'array'];

    /** @var array<class-string, true> the classes being described, to notice one which holds itself */
    private array $inside = [];

    #[Override]
    public function hydrate(string $class, array $data): object
    {
        $violations = [];
        $object = $this->object($class, $data, '', $violations);

        return $object === null || $violations !== [] ? throw new InvalidArguments($violations) : $object;
    }

    #[Override]
    public function describe(string $class): JsonSchema
    {
        return JsonSchema::of($this->described($class));
    }

    /**
     * @param class-string $class
     *
     * @return array<string, mixed>
     */
    private function described(string $class): array
    {
        if (isset($this->inside[$class])) {
            throw new LogicException("{$class} holds itself, which a simple hydrator does not describe.");
        }

        $this->inside[$class] = true;
        $properties = [];
        $required = [];

        try {
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $properties[$parameter->name] = $this->rules($parameter);

                if (!$parameter->isOptional()) {
                    $required[] = $parameter->name;
                }
            }
        } finally {
            unset($this->inside[$class]);
        }

        return ['type' => 'object', 'properties' => $properties, ...$required === [] ? [] : ['required' => $required], 'additionalProperties' => false];
    }

    /** @return array<string, mixed>|true */
    private function rules(ReflectionParameter $parameter): array|true
    {
        $type = $this->type($parameter);
        $name = $type->getName();
        $rules = match (true) {
            $name === 'mixed' => true,
            isset(self::TYPES[$name]) => ['type' => self::TYPES[$name]],
            is_a($name, BackedEnum::class, true) => ['enum' => Rules::values($name)],
            is_a(DateTimeImmutable::class, $name, true) => ['type' => 'string', 'anyOf' => [['format' => 'date'], ['format' => 'date-time']]],
            class_exists($name) => $this->described($name),
            default => throw $this->unknown($parameter, $name),
        };

        return $type->allowsNull() ? Rules::orNull($rules) : $rules;
    }

    private function type(ReflectionParameter $parameter): ReflectionNamedType
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType ? $type : throw new LogicException("{$parameter->getDeclaringClass()?->name}::\${$parameter->name} must have one type.");
    }

    private function unknown(ReflectionParameter $parameter, string $type): LogicException
    {
        return new LogicException("{$parameter->getDeclaringClass()?->name}::\${$parameter->name} has the type {$type}, which a simple hydrator does not build.");
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $data
     * @param list<Violation>      $violations
     *
     * @return null|T null when there are violations
     */
    private function object(string $class, array $data, string $place, array &$violations): ?object
    {
        $reflection = new ReflectionClass($class);
        $before = \count($violations);
        $values = [];

        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->name;
            $pointer = "{$place}/{$name}";

            if (\array_key_exists($name, $data)) {
                $values[$name] = $this->value($parameter, $data[$name], $pointer, $violations);
                unset($data[$name]);
            } elseif (!$parameter->isOptional()) {
                $violations[] = new Violation($pointer, 'required', 'It is required.');
            }
        }

        foreach (array_keys($data) as $name) {
            $violations[] = new Violation("{$place}/{$name}", 'unknown', 'There is no such argument.');
        }

        if ($before !== \count($violations)) {
            return null;
        }

        try {
            return $reflection->newInstance(...$values);
        } catch (ReflectionException $exception) {
            throw new LogicException("{$class} cannot be built from arguments: {$exception->getMessage()}", previous: $exception);
        }
    }

    /** @param list<Violation> $violations */
    private function value(ReflectionParameter $parameter, mixed $value, string $pointer, array &$violations): mixed
    {
        $type = $this->type($parameter);

        if ($value === null && $type->allowsNull()) {
            return null;
        }

        $name = $type->getName();

        $keyOf = ($parameter->getAttributes(KeyOf::class)[0] ?? null)?->newInstance();

        if ($name === 'int' && $keyOf !== null) {
            $value = self::number($value);
        }

        if ($name === 'array' && $keyOf !== null) {
            return $this->keys($keyOf->class, $value, $pointer, $violations);
        }

        if ($value instanceof stdClass && class_exists($name)) {
            return $this->object($name, Reading\Choices::fields($value), $pointer, $violations);
        }

        $made = match (true) {
            $name === 'mixed' => $value,
            $name === 'string' => \is_string($value) ? $value : null,
            $name === 'int' => \is_int($value) ? $value : null,
            $name === 'float' => \is_int($value) || \is_float($value) ? (float) $value : null,
            $name === 'bool' => \is_bool($value) ? $value : null,
            $name === 'array' => \is_array($value) ? $value : null,
            is_a($name, BackedEnum::class, true) => $this->enum($name, $value),
            is_a(DateTimeImmutable::class, $name, true) => $this->moment($value),
            class_exists($name) => null,
            default => throw $this->unknown($parameter, $name),
        };

        if ($made === null && $name !== 'mixed') {
            $violations[] = new Violation($pointer, 'type', "It must be of type {$this->called($name)}.");
        }

        return $made;
    }

    /**
     * @param class-string    $class
     * @param list<Violation> $violations
     *
     * @return list<int|string>
     */
    private function keys(string $class, mixed $value, string $pointer, array &$violations): array
    {
        $type = 'string';

        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            $type = $property->getAttributes(Key::class) === [] ? $type : (string) $property->getType();
        }

        if (!\is_array($value)) {
            $violations[] = new Violation($pointer, 'type', 'It must be of type array.');

            return [];
        }

        $keys = [];

        foreach (array_values($value) as $index => $one) {
            $key = $type === 'int' ? self::number($one) : $one;

            if (\is_int($key) || \is_string($key)) {
                $keys[] = $key;
            } else {
                $violations[] = new Violation("{$pointer}/{$index}", 'type', "It must be of type {$type}.");
            }
        }

        return $keys;
    }

    /** The protocol sends the number of a key as a string, in one way only. */
    private static function number(mixed $value): ?int
    {
        return \is_string($value) && (string) (int) $value === $value ? (int) $value : null;
    }

    /** @param class-string<BackedEnum> $class */
    private function enum(string $class, mixed $value): ?BackedEnum
    {
        foreach ($class::cases() as $case) {
            if ($case->value === $value) {
                return $case;
            }
        }

        return null;
    }

    private function moment(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value) || preg_match('/^\d{4}-\d\d-\d\d(T\d\d:\d\d:\d\d(\.\d{1,6})?(Z|[+-]\d\d:\d\d))?$/D', $value) !== 1) {
            return null;
        }

        $made = date_create_immutable($value);

        return $made === false || $made->format('Y-m-d') !== substr($value, 0, 10) ? null : $made;
    }

    private function called(string $name): string
    {
        return class_exists($name) || enum_exists($name) || interface_exists($name) ? match (true) {
            is_a($name, BackedEnum::class, true) => 'enum, one of its values',
            is_a(DateTimeImmutable::class, $name, true) => 'date',
            default => 'object',
        } : $name;
    }
}
