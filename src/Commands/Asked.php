<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Reading\Choices;
use JsonException;
use stdClass;

/**
 * One command as the client sent it.
 *
 * @internal
 */
final readonly class Asked
{
    /**
     * @param array<string, mixed> $arguments
     * @param array<Seen>          $seen
     */
    private function __construct(public int $seq, public string $name, public array $arguments, public array $seen, public string $hash) {}

    /** @throws Malformed */
    public static function of(mixed $command): self
    {
        $command = $command instanceof stdClass ? $command : new stdClass();
        $seq = $command->seq ?? null;
        $name = $command->name ?? null;
        $arguments = $command->args ?? new stdClass();
        $seen = $command->seen ?? [];

        if (!\is_int($seq) || $seq < 1 || !\is_string($name) || !$arguments instanceof stdClass || !\is_array($seen)) {
            throw new Malformed('A command must be an object with seq, a positive number, and name; args must be an object and seen a list.');
        }

        try {
            return new self($seq, $name, Choices::fields($arguments), array_map(self::seen(...), $seen), Canonical::hash([$name, $arguments, $seen]));
        } catch (JsonException $exception) {
            throw new Malformed($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @throws JsonException
     * @throws Malformed
     */
    private static function seen(mixed $seen): Seen
    {
        $seen = $seen instanceof stdClass ? $seen : new stdClass();
        $type = $seen->t ?? null;
        $key = $seen->k ?? null;
        $version = $seen->version ?? null;
        $own = $seen->own ?? [];

        if (!\is_string($type) || !\is_string($key) || !\is_array($own)) {
            throw new Malformed('seen must hold t, k, version and own, the numbers of commands.');
        }

        $own = array_map(static fn(mixed $seq): int => \is_int($seq) ? $seq : throw new Malformed('seen must hold t, k, version and own, the numbers of commands.'), $own);
        sort($own);

        return new Seen($type, $key, $version === null ? null : Canonical::json($version), $own);
    }
}
