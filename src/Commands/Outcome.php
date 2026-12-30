<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use EugeneErg\Sync\Reading\Choices;
use JsonException;
use LogicException;
use stdClass;

/**
 * What an entry of the journal says.
 *
 * @internal
 */
final readonly class Outcome
{
    /**
     * @param stdClass                                       $answer   what the client gets, without seq
     * @param array<string, array{null|string, null|string}> $versions the versions of the records before the command and after it
     */
    public function __construct(public stdClass $answer, public array $versions = []) {}

    /** @throws JsonException */
    public function entry(string $hash): Entry
    {
        return new Entry($hash, json_encode(['answer' => $this->answer, 'versions' => (object) $this->versions], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    public static function of(Entry $entry): self
    {
        $content = json_decode($entry->content);

        if (!$content instanceof stdClass || !$content->answer instanceof stdClass || !$content->versions instanceof stdClass) {
            throw new LogicException('The journal has not kept the content of an entry as it was.');
        }

        $versions = [];

        foreach (Choices::fields($content->versions) as $id => $pair) {
            $before = \is_array($pair) ? $pair[0] ?? null : null;
            $after = \is_array($pair) ? $pair[1] ?? null : null;
            $versions[$id] = [\is_string($before) ? $before : null, \is_string($after) ? $after : null];
        }

        return new self($content->answer, $versions);
    }

    /** @return array<string, mixed> */
    public function numbered(int $seq): array
    {
        return ['seq' => $seq, ...Choices::fields($this->answer)];
    }
}
