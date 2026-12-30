<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use EugeneErg\Sync\Schema\FieldType;
use EugeneErg\Sync\Schema\ValueKind;
use LogicException;

/**
 * Turns the values of the project into the values of the protocol.
 *
 * @internal
 */
final class Values
{
    /** The largest integer every client reads without a loss. */
    private const int SAFE = 9_007_199_254_740_991;

    public static function of(FieldType $type, mixed $value, string $place): mixed
    {
        if ($value === null && $type->nullable) {
            return null;
        }

        return match ($type->kind) {
            ValueKind::Json => new Raw($value),
            ValueKind::Text, ValueKind::Decimal => \is_string($value) ? $value : throw self::wrong($type, $value, $place),
            ValueKind::Bool => \is_bool($value) ? $value : throw self::wrong($type, $value, $place),
            ValueKind::Int => self::int($type, $value, $place),
            ValueKind::Float => \is_float($value) || \is_int($value) ? $value : throw self::wrong($type, $value, $place),
            ValueKind::Enum => $value instanceof BackedEnum ? $value->value : throw self::wrong($type, $value, $place),
            ValueKind::Date => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : throw self::wrong($type, $value, $place),
            ValueKind::DateTime => $value instanceof DateTimeInterface ? self::utc($value) : throw self::wrong($type, $value, $place),
            ValueKind::List => self::list($type, $value, $place),
            ValueKind::Object => self::object($type, $value, $place),
        };
    }

    /** A value written whole, without links. */
    public static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Value => (object) array_map(self::plain(...), $value->fields),
            $value instanceof Raw => $value->data,
            \is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    private static function int(FieldType $type, mixed $value, string $place): int
    {
        if (!\is_int($value)) {
            throw self::wrong($type, $value, $place);
        }

        if (abs($value) > self::SAFE) {
            throw new LogicException("{$place} is an integer JavaScript cannot hold, send it as #[Field('decimal')].");
        }

        return $value;
    }

    private static function utc(DateTimeInterface $moment): string
    {
        $utc = DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone('UTC'));

        return $utc->format(ltrim($utc->format('u'), '0') . '0' === '0' ? 'Y-m-d\TH:i:s\Z' : 'Y-m-d\TH:i:s.u\Z');
    }

    /** @return list<mixed> */
    private static function list(FieldType $type, mixed $value, string $place): array
    {
        if (!\is_array($value) || !array_is_list($value) || $type->element === null) {
            throw self::wrong($type, $value, $place);
        }

        $items = [];

        foreach ($value as $index => $item) {
            $items[] = self::of($type->element, $item, "{$place}[{$index}]");
        }

        return $items;
    }

    private static function object(FieldType $type, mixed $value, string $place): Value
    {
        if (!\is_object($value)) {
            throw self::wrong($type, $value, $place);
        }

        $properties = get_object_vars($value);
        $fields = [];

        foreach ($type->fields as $name => $field) {
            $fields[$name] = self::of($field, $properties[$name] ?? null, "{$place}->{$name}");
        }

        return new Value($fields);
    }

    private static function wrong(FieldType $type, mixed $value, string $place): LogicException
    {
        return new LogicException("{$place} must be of type {$type->kind->value}, " . get_debug_type($value) . ' given.');
    }
}
