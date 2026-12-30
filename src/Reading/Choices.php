<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\Link;
use EugeneErg\Sync\Schema\RecordType;
use EugeneErg\Sync\Schema\Schema;
use JsonException;
use stdClass;

/**
 * Reads the selection of one portion and checks it against the schema.
 *
 * @internal
 */
final class Choices
{
    /** @var array<string, string> what a name of a type already means in this portion */
    private array $meanings = [];

    private function __construct(private readonly Schema $schema, private readonly Limits $limits) {}

    /**
     * @param class-string $class
     *
     * @throws JsonException
     * @throws ReadError
     */
    public static function of(Schema $schema, Limits $limits, string $class, mixed $select): Choice
    {
        return (new self($schema, $limits))->choice($class, $select, '');
    }

    /** @throws ReadError */
    public static function page(Limits $limits, mixed $page, string $place): Page
    {
        if (!$page instanceof stdClass && $page !== null) {
            throw new ReadError(ErrorCode::InvalidSelect, "{$place} must be an object.");
        }

        $size = $page->size ?? $limits->page;
        $after = $page->after ?? null;
        $until = $page->until ?? null;

        if (!\is_int($size) || $size < 1 || ($after !== null && !\is_string($after)) || ($until !== null && !\is_string($until))) {
            throw new ReadError(ErrorCode::InvalidSelect, "{$place} must have a positive size, and the cursors after and until as strings.");
        }

        return new Page(min($size, $limits->maxPage), $after, $until);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ReadError
     */
    public static function arguments(mixed $arguments, string $place): array
    {
        return match (true) {
            $arguments === null => [],
            $arguments instanceof stdClass => self::fields($arguments),
            default => throw new ReadError(ErrorCode::InvalidArgs, "{$place} must be an object."),
        };
    }

    /** @return array<string, mixed> */
    public static function fields(stdClass $object): array
    {
        $fields = [];

        foreach (get_object_vars($object) as $name => $value) {
            $fields[(string) $name] = $value;
        }

        return $fields;
    }

    /**
     * @param class-string $class
     *
     * @throws JsonException
     * @throws ReadError
     */
    private function choice(string $class, mixed $select, string $place): Choice
    {
        if (!$select instanceof stdClass) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place} must be an object.");
        }

        $type = $this->schema->type($class);
        $choice = new Choice($class);

        if ($type->version !== null) {
            $choice->fields[$type->version->name] = $type->version->type; // the version is always sent
        }

        foreach (self::fields($select) as $name => $asked) {
            if ($asked === true) {
                if (isset($type->fields[$name])) {
                    $choice->fields[$name] = $type->fields[$name];
                } elseif ($name !== $type->key) {
                    throw $this->unknown($type, $name, $place);
                }

                continue;
            }

            if (!$asked instanceof stdClass) {
                throw new ReadError(ErrorCode::InvalidSelect, "select{$place}/{$name} must be true or an object.");
            }

            $choice->links[$name] = $this->link($type, $choice, $name, $asked, "{$place}/{$name}");
        }

        return $choice;
    }

    /**
     * @throws JsonException
     * @throws ReadError
     */
    private function link(RecordType $type, Choice $around, string $name, stdClass $asked, string $place): LinkChoice
    {
        $field = $asked->field ?? $name;
        $link = \is_string($field) ? $type->links[$field] ?? null : null;

        if ($link === null) {
            throw $this->unknown($type, \is_string($field) ? $field : $name, $place);
        }

        if ($name !== $field && (preg_match('/^[A-Za-z_][\w~]*$/D', $name) !== 1 || isset($type->fields[$name]) || isset($type->links[$name]) || $name === $type->key)) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place}: the second name of a link must not be a field of '{$type->name}'.");
        }

        if (!$link->many && (isset($asked->args) || isset($asked->page))) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place} is one record, it takes no args and no page.");
        }

        if ($link->many && !$link->paged && isset($asked->page)) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place} is a list without pages.");
        }

        $repeat = $asked->repeat ?? null;

        if ($repeat !== null && (!\is_int($repeat) || $repeat < 1 || isset($asked->select))) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place}: repeat is a positive number and stands instead of select.");
        }

        if ($repeat !== null && $link->target !== $type->class) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place}: only a link of '{$type->name}' to itself can be repeated.");
        }

        $arguments = self::arguments($asked->args ?? null, "select{$place}/args");
        $page = $link->paged ? self::page($this->limits, $asked->page ?? null, "select{$place}/page") : null;
        $question = $this->remember($type, $name, $link, $arguments, $page, $repeat, $place);

        return new LinkChoice(
            $link,
            $arguments,
            $page,
            $repeat === null ? $this->choice($link->target, $asked->select ?? null, $place) : $around,
            $repeat,
            $question,
        );
    }

    /**
     * A record is answered once, so one name of its type means the same everywhere in the portion.
     *
     * @param array<string, mixed> $arguments
     *
     * @throws JsonException
     * @throws ReadError
     */
    private function remember(RecordType $type, string $name, Link $link, array $arguments, ?Page $page, ?int $repeat, string $place): string
    {
        $meaning = Canonical::json([$type->name, $link->name, $arguments, [$page?->size, $page?->after, $page?->until], $repeat]);
        $known = $this->meanings["{$type->name}:{$name}"] ??= $meaning;

        if ($known !== $meaning) {
            throw new ReadError(ErrorCode::InvalidSelect, "select{$place}: '{$name}' of '{$type->name}' is asked with other args or another page elsewhere, give it a second name.");
        }

        return $meaning;
    }

    private function unknown(RecordType $type, string $name, string $place): ReadError
    {
        return isset($type->links[$name])
            ? new ReadError(ErrorCode::InvalidSelect, "select{$place}/{$name} is a link, it needs select.")
            : new ReadError(ErrorCode::UnknownField, "'{$type->name}' has no " . (isset($type->fields[$name]) ? 'link' : 'field') . " '{$name}'.");
    }
}
