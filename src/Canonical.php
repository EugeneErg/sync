<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use JsonException;
use stdClass;

/**
 * One text for equal values: the keys of objects are sorted by bytes.
 *
 * @internal
 */
final class Canonical
{
    /** @throws JsonException */
    public static function json(mixed $value): string
    {
        return json_encode(self::sorted($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
    }

    /** @throws JsonException */
    public static function hash(mixed $value): string
    {
        return hash('xxh128', self::json($value));
    }

    private static function sorted(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = array_map(self::sorted(...), get_object_vars($value));
            ksort($fields, SORT_STRING);

            return (object) $fields;
        }

        if (!\is_array($value)) {
            return $value;
        }

        $value = array_map(self::sorted(...), $value);

        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
