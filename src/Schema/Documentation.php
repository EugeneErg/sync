<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use EugeneErg\Sync\Contracts\Describer;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\SyncSchema\Arguments;
use EugeneErg\SyncSchema\Check;
use EugeneErg\SyncSchema\Command;
use EugeneErg\SyncSchema\Document;
use EugeneErg\SyncSchema\Field;
use EugeneErg\SyncSchema\Gives;
use EugeneErg\SyncSchema\JsonSchema;
use EugeneErg\SyncSchema\Key;
use EugeneErg\SyncSchema\KeyOf;
use EugeneErg\SyncSchema\KeyType;
use EugeneErg\SyncSchema\Limits as DocumentLimits;
use EugeneErg\SyncSchema\ManyField;
use EugeneErg\SyncSchema\NewKey;
use EugeneErg\SyncSchema\OneField;
use EugeneErg\SyncSchema\Problem;
use EugeneErg\SyncSchema\Read;
use EugeneErg\SyncSchema\Type;
use EugeneErg\SyncSchema\ValueField;
use EugeneErg\SyncSchema\Version as DocumentVersion;
use ReflectionException;
use stdClass;

/** Tells a front what the server has, by the standard: https://eugeneerg.github.io/docs/standards/sync/schema */
final class Documentation
{
    /** What is said of an argument besides its rules. */
    private const array NOTES = ['title' => 1, 'description' => 1, 'deprecated' => 1];

    /** How many keys there may be in a list. */
    private const array COUNTS = ['minItems' => 1, 'maxItems' => 1, 'uniqueItems' => 1];

    /** @var array<string, string> the classes of the values by their names in the document */
    private array $classes = [];

    /** @var array<string, JsonSchema> */
    private array $definitions = [];

    private function __construct(private readonly Schema $schema, private readonly Describer $describer) {}

    /**
     * @param Describer    $describer     the hydrator of the project, or what knows its rules
     * @param positive-int $retentionDays for how long the journal remembers a command
     *
     * @throws ReflectionException
     * @throws InvalidSchema       when the classes say what the standard has no words for
     */
    public static function of(Schema $schema, Describer $describer = new SimpleHydrator(), Limits $limits = new Limits(), int $retentionDays = 30): Document
    {
        $documentation = new self($schema, $describer);
        $types = [];

        foreach ($schema->types as $type) {
            $types[$type->name] = $documentation->type($type);
        }

        $document = new Document(
            $types,
            array_map($documentation->read(...), $schema->reads),
            array_map($documentation->command(...), $schema->commands),
            $documentation->definitions,
            new DocumentLimits($limits->maxPage, $limits->commands, $retentionDays),
        );
        $problems = Check::problems($document);

        return $problems === []
            ? $document
            : throw new InvalidSchema("The front cannot be told of the server:\n" . implode("\n", array_map(static fn(Problem $problem): string => $problem->text(), $problems)));
    }

    /** @throws ReflectionException */
    private function type(RecordType $type): Type
    {
        $fields = [];

        foreach ($type->fields as $name => $field) {
            if ($name !== $type->version?->name) {
                $fields[$name] = new ValueField($this->value($field), \in_array($name, $type->hidden, true), Comments::ofProperty($type->class, $name));
            }
        }

        foreach ($type->links as $name => $link) {
            $fields[$name] = $this->link($type, $link);
        }

        return new Type(
            new Key($type->key, $type->intKey ? KeyType::Integer : KeyType::String),
            $fields,
            $type->version === null ? null : new DocumentVersion($type->version->name, $this->value($type->version->type)),
            isset($this->schema->lookups[$type->class]),
            Comments::ofClass($type->class),
        );
    }

    /** @throws ReflectionException */
    private function link(RecordType $owner, Link $link): Field
    {
        $target = $this->schema->type($link->target)->name;

        if (!$link->many) {
            return new OneField($target, \in_array($link->name, $owner->hidden, true), Comments::ofProperty($owner->class, $link->name));
        }

        $list = $this->schema->list($owner->class, $link->name);

        return new ManyField($target, $link->paged, $this->arguments($list->arguments), description: Comments::ofMethod($list->service, $list->name), isDeprecated: $list->deprecated);
    }

    /** @throws ReflectionException */
    private function read(ReadMethod $read): Read
    {
        return new Read(
            $this->schema->type($read->class)->name,
            match ($read->method->result) {
                Result::One => Gives::One,
                Result::Records => Gives::List,
                Result::Slice => Gives::Page,
            },
            $this->arguments($read->method->arguments),
            $read->key,
            Comments::ofMethod($read->method->service, $read->method->name),
            isDeprecated: $read->method->deprecated,
        );
    }

    /** @throws ReflectionException */
    private function command(CommandMethod $command): Command
    {
        return new Command(
            $this->arguments($command->arguments),
            $command->result === null ? null : $this->value($command->result),
            $command->anyVersion,
            $command->replaceable,
            $command->rejects,
            Comments::ofMethod($command->service, $command->method),
            isDeprecated: $command->deprecated,
        );
    }

    /**
     * @param null|class-string $class
     *
     * @throws ReflectionException
     */
    private function arguments(?string $class): Arguments
    {
        if ($class === null) {
            return new Arguments();
        }

        $rules = $this->describer->describe($class)->data;
        $keys = [];

        $properties = $rules instanceof stdClass && ($rules->properties ?? null) instanceof stdClass ? get_object_vars($rules->properties) : [];

        foreach (KeyArguments::of($class) as $key) {
            $type = $this->schema->type($key->class)->name;
            $keys[$key->name] = $key->role->creates() ? new NewKey($type, $key->role === KeyRole::Created) : new KeyOf($type, $key->role === KeyRole::Mentioned);

            if (isset($properties[$key->name])) { // the check tells of the one that is not there
                $properties[$key->name] = self::key($properties[$key->name], $key->isList);
            }
        }

        $files = [];

        foreach (FileArguments::of($class) as $file) {
            $files[] = $file->name;

            if (isset($properties[$file->name])) {
                $properties[$file->name] = self::key($properties[$file->name], $file->isList);
            }
        }

        foreach ($properties as $name => $rule) {
            $properties[$name] = self::told($rule, Comments::ofProperty($class, (string) $name));
        }

        if ($properties !== [] && $rules instanceof stdClass) {
            $rules = (object) [...get_object_vars($rules), 'properties' => (object) $properties];
        }

        return new Arguments(new JsonSchema($rules), $keys, $files);
    }

    /** What the hydrator of the project has said itself is better. */
    private static function told(mixed $rule, ?string $description): mixed
    {
        $rules = $rule === true ? [] : $rule;

        if ($rules instanceof stdClass) {
            $rules = get_object_vars($rules);
        }

        return $description === null || !\is_array($rules) ? $rule : (object) [...$rules, 'description' => $rules['description'] ?? $description];
    }

    /** A key goes as a string, whatever it is in PHP, and no rule is for it: a temporary one may be in its place. */
    private static function key(mixed $rule, bool $isList): stdClass
    {
        $rules = $rule instanceof stdClass ? get_object_vars($rule) : [];
        $ways = [$rules];

        foreach (\is_array($rules['anyOf'] ?? null) ? $rules['anyOf'] : [] as $way) {
            $ways[] = $way instanceof stdClass ? get_object_vars($way) : [];
        }

        $type = $isList ? 'array' : 'string';
        $counts = [];
        $isNullable = false;

        foreach ($ways as $way) {
            $own = (array) ($way['type'] ?? []);
            $isNullable = $isNullable || \in_array('null', $own, true);
            $counts += \in_array('array', $own, true) ? array_intersect_key($way, self::COUNTS) : [];
        }

        return (object) [
            ...array_intersect_key($rules, self::NOTES),
            'type' => $isNullable ? [$type, 'null'] : $type,
            ...$isList ? ['items' => (object) ['type' => 'string'], ...$counts] : [],
        ];
    }

    /** @throws ReflectionException */
    private function value(FieldType $type): JsonSchema
    {
        return JsonSchema::of($this->rules($type));
    }

    /**
     * @return array<string, mixed>|true
     *
     * @throws ReflectionException
     */
    private function rules(FieldType $type): array|true
    {
        $rules = match ($type->kind) {
            ValueKind::Json => true,
            ValueKind::Text => ['type' => 'string'],
            ValueKind::Int => ['type' => 'integer'],
            ValueKind::Float => ['type' => 'number'],
            ValueKind::Bool => ['type' => 'boolean'],
            ValueKind::Decimal => ['type' => 'string', 'format' => 'decimal'],
            ValueKind::Date => ['type' => 'string', 'format' => 'date'],
            ValueKind::DateTime => ['type' => 'string', 'format' => 'date-time'],
            ValueKind::Enum => ['enum' => $type->values],
            ValueKind::List => ['type' => 'array', 'items' => $this->rules($type->element ?? new FieldType(ValueKind::Json))],
            ValueKind::Object => ['$ref' => '#/$defs/' . $this->defined($type)],
        };

        return $type->nullable ? Rules::orNull($rules) : $rules;
    }

    /**
     * Describes the class of a value once, and gives its name.
     *
     * @throws ReflectionException
     */
    private function defined(FieldType $type): string
    {
        $class = $type->class;
        $parts = explode('\\', $class);
        $name = $parts[\count($parts) - 1];

        if (($this->classes[$name] ?? $class) !== $class) {
            $name = implode('_', $parts); // another class has the short name already
        }

        if (!isset($this->definitions[$name])) {
            $this->classes[$name] = $class;
            $description = class_exists($class) ? Comments::ofClass($class) : null;
            $properties = [];

            foreach ($type->fields as $field => $value) {
                $properties[$field] = self::told($this->rules($value), class_exists($class) ? Comments::ofProperty($class, $field) : null);
            }

            $this->definitions[$name] = JsonSchema::of([
                'type' => 'object',
                ...$description === null ? [] : ['description' => $description],
                'properties' => $properties,
                'required' => array_keys($type->fields),
            ]);
        }

        return $name;
    }
}
