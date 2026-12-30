<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use BackedEnum;
use DateTimeInterface;
use EugeneErg\Sync\Attributes\Field;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Reading\Hidden;
use EugeneErg\Sync\Reading\Lazy;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;

/**
 * Tells the type of a field in the protocol by its type in PHP.
 *
 * @internal
 */
final class FieldTypes
{
    private const array NAMED = ['decimal' => ValueKind::Decimal, 'date' => ValueKind::Date, 'json' => ValueKind::Json];
    private const array KINDS = self::NAMED + [
        'string' => ValueKind::Text,
        'int' => ValueKind::Int,
        'float' => ValueKind::Float,
        'bool' => ValueKind::Bool,
    ];

    /** @var list<class-string> the classes being described, to notice a value which holds itself */
    private array $inside = [];

    public function of(ReflectionProperty $property): FieldType
    {
        $place = $property->class . '::$' . $property->name;
        [$names, $nullable] = $this->names($property);
        $field = ($property->getAttributes(Field::class)[0] ?? null)?->newInstance();

        if ($field?->type !== null) {
            $kind = self::NAMED[$field->type]
                ?? throw new InvalidSchema("{$place}: #[Field('{$field->type}')] is unknown, take 'decimal', 'date' or 'json'.");

            return new FieldType($kind, $nullable || $kind === ValueKind::Json);
        }

        if ($field?->list !== null) {
            return new FieldType(ValueKind::List, $nullable, $this->named($field->list, $place));
        }

        if (\count($names) !== 1) {
            throw new InvalidSchema("{$place} must have one type besides null, Hidden and Lazy.");
        }

        return $this->named($names[0], $place, $nullable);
    }

    /** What a command answers; null when it returns nothing. */
    public function returned(ReflectionMethod $method): ?FieldType
    {
        $place = "{$method->class}::{$method->name}()";
        [$names, $nullable] = $this->names($method);

        if ($names === ['void'] || $names === ['never']) {
            return null;
        }

        if (\count($names) !== 1) {
            throw new InvalidSchema("{$place} must return nothing or one type.");
        }

        return $this->named($names[0], $place, $nullable);
    }

    /** @return array{list<string>, bool} the names of the types which tell of the value, and whether it may be null */
    public function names(ReflectionMethod|ReflectionProperty $property): array
    {
        $type = $property instanceof ReflectionProperty ? $property->getType() : $property->getReturnType();
        $parts = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
        $names = [];

        foreach ($parts as $part) {
            if ($part instanceof ReflectionNamedType && !\in_array($part->getName(), ['null', Hidden::class, Lazy::class], true)) {
                $names[] = $part->getName() === 'self' ? $property->class : $part->getName();
            }
        }

        return [$names, $type?->allowsNull() ?? true];
    }

    public function hides(ReflectionProperty $property): bool
    {
        $type = $property->getType();

        foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [] as $part) {
            if ($part instanceof ReflectionNamedType && $part->getName() === Hidden::class) {
                return true;
            }
        }

        return false;
    }

    private function named(string $name, string $place, bool $nullable = false): FieldType
    {
        $kind = self::KINDS[$name] ?? null;

        if ($kind !== null) {
            return new FieldType($kind, $nullable);
        }

        if (is_a($name, DateTimeInterface::class, true)) {
            return new FieldType(ValueKind::DateTime, $nullable);
        }

        if (is_a($name, BackedEnum::class, true)) {
            return new FieldType(ValueKind::Enum, $nullable, values: Rules::values($name));
        }

        if (!class_exists($name)) {
            throw new InvalidSchema("{$place} has the type {$name}, which the protocol does not know: name it with #[Field].");
        }

        return new FieldType(ValueKind::Object, $nullable, fields: $this->fields($name, $place), class: $name);
    }

    /**
     * @param class-string $class
     *
     * @return array<string, FieldType>
     */
    private function fields(string $class, string $place): array
    {
        $reflection = new ReflectionClass($class);

        if ($reflection->getAttributes(Type::class) !== []) {
            throw new InvalidSchema("{$place} holds the record {$class}: keep its key and mark it #[One({$reflection->getShortName()}::class)].");
        }

        if (\in_array($class, $this->inside, true)) {
            throw new InvalidSchema("{$class} holds itself: a value is sent whole, make it a record with #[Type] and #[Key].");
        }

        $this->inside[] = $class;
        $fields = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getAttributes(Key::class) !== [] || $property->getAttributes(One::class) !== []) {
                throw new InvalidSchema("{$class}::\${$property->name}: only a record has keys and links, add #[Type] to {$class}.");
            }

            $fields[$property->name] = $this->of($property);
        }

        array_pop($this->inside);

        if ($fields === []) {
            throw new InvalidSchema("{$place}: {$class} has no public fields to send.");
        }

        return $fields;
    }
}
