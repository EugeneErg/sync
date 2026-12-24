<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use BackedEnum;

/**
 * Parts of a JSON Schema, as arrays.
 *
 * @internal
 */
final class Rules
{
    /**
     * @param class-string<BackedEnum> $class
     *
     * @return list<int|string>
     */
    public static function values(string $class): array
    {
        $values = [];

        foreach ($class::cases() as $case) {
            $values[] = $case->value;
        }

        return $values;
    }

    /**
     * The same, or null.
     *
     * @param array<string, mixed>|true $rules
     *
     * @return array<string, mixed>|true
     */
    public static function orNull(array|true $rules): array|true
    {
        return match (true) {
            $rules === true => true,
            \is_array($rules['enum'] ?? null) => ['enum' => [...$rules['enum'], null]],
            isset($rules['type']) => [...$rules, 'type' => [$rules['type'], 'null']],
            default => ['anyOf' => [$rules, ['type' => 'null']]],
        };
    }
}
