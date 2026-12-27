<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\ForGuests;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\Needs;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version as VersionAttribute;
use EugeneErg\Sync\Commands\Context as CommandContext;
use EugeneErg\Sync\Contracts\Right;
use EugeneErg\Sync\Reading\Context;
use EugeneErg\Sync\Reading\Page;
use EugeneErg\Sync\Reading\Selection;
use EugeneErg\Sync\Reading\Slice;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/** Reads the attributes of the project once and checks that they agree. */
final class Compiler
{
    private readonly FieldTypes $fieldTypes;

    /** @var array<class-string, RecordType> */
    private array $types = [];

    /** @var array<string, ReadMethod> */
    private array $reads = [];

    /** @var array<class-string, Method> */
    private array $lookups = [];

    /** @var array<class-string, array<string, Method>> */
    private array $lists = [];

    /** @var array<string, CommandMethod> */
    private array $commands = [];

    private function __construct()
    {
        $this->fieldTypes = new FieldTypes();
    }

    /**
     * @param list<class-string> $services the classes whose methods give the data
     *
     * @throws ReflectionException
     * @throws InvalidSchema       what is wrong with the classes and how to fix it
     */
    public static function compile(array $services): Schema
    {
        $compiler = new self();

        foreach ($services as $service) {
            foreach ((new ReflectionClass($service))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $compiler->method($service, $method);
            }
        }

        $compiler->check();
        $compiler->checkCommands();
        ksort($compiler->types);
        ksort($compiler->reads);
        ksort($compiler->commands);

        return new Schema(
            $compiler->types,
            $compiler->reads,
            $compiler->lookups,
            $compiler->lists,
            $compiler->commands,
            hash('xxh128', serialize([$compiler->types, $compiler->reads])),
        );
    }

    /**
     * @param class-string $service
     *
     * @throws ReflectionException
     */
    private function method(string $service, ReflectionMethod $method): void
    {
        $place = "{$service}::{$method->name}()";
        $this->checkAccess($method, $place);

        foreach ($method->getAttributes(Read::class) as $attribute) {
            $read = $attribute->newInstance();
            $this->type($read->class);

            if (isset($this->reads[$read->name])) {
                throw new InvalidSchema("{$place}: the read '{$read->name}' is already given by {$this->reads[$read->name]->method->service}::{$this->reads[$read->name]->method->name}().");
            }

            if (preg_match('/^[A-Za-z_]\w*$/D', $read->name) !== 1) {
                throw new InvalidSchema("{$place}: the read '{$read->name}' must be named with letters, digits and _.");
            }

            $this->reads[$read->name] = new ReadMethod($read->name, $read->class, $this->described($service, $method, false), $read->key);
        }

        foreach ($method->getAttributes(Lookup::class) as $attribute) {
            $class = $attribute->newInstance()->class;
            $this->type($class);

            if (isset($this->lookups[$class])) {
                throw new InvalidSchema("{$place}: {$class} already has a #[Lookup], {$this->lookups[$class]->service}::{$this->lookups[$class]->name}().");
            }

            $lookup = $this->described($service, $method, true);

            if ($lookup->result !== Result::Records || $lookup->arguments !== null || \in_array(Parameter::Page, $lookup->parameters, true)) {
                throw new InvalidSchema("{$place}: a #[Lookup] takes the keys, may take Selection and Context, and returns an array or an iterable of records.");
            }

            $this->lookups[$class] = $lookup;
        }

        foreach ($method->getAttributes(ListOf::class) as $attribute) {
            $list = $attribute->newInstance();
            $link = $this->type($list->class)->links[$list->name] ?? null;

            if ($link?->many !== true) {
                throw new InvalidSchema("{$place}: {$list->class} has no #[Many('{$list->name}', ...)].");
            }

            if (isset($this->lists[$list->class][$list->name])) {
                throw new InvalidSchema("{$place}: the list '{$list->name}' of {$list->class} already has a #[ListOf].");
            }

            $described = $this->described($service, $method, true);

            if ($described->result !== Result::Records || $link->paged !== \in_array(Parameter::Page, $described->parameters, true)) {
                throw new InvalidSchema($link->paged
                    ? "{$place}: a list with pages takes the keys of the owners and Page, and returns array<key, Slice>."
                    : "{$place}: a list without pages takes the keys of the owners, does not take Page, and returns array<key, list<record>>.");
            }

            $this->lists[$list->class][$list->name] = $described;
        }

        foreach ($method->getAttributes(Command::class) as $attribute) {
            $command = $attribute->newInstance();

            if (isset($this->commands[$command->name])) {
                throw new InvalidSchema("{$place}: the command '{$command->name}' is already done by {$this->commands[$command->name]->service}::{$this->commands[$command->name]->method}().");
            }

            if (preg_match('/^[A-Za-z_]\w*$/D', $command->name) !== 1) {
                throw new InvalidSchema("{$place}: the command '{$command->name}' must be named with letters, digits and _.");
            }

            $this->commands[$command->name] = $this->command($service, $method, $command, $place);
        }
    }

    /**
     * @param class-string $service
     *
     * @throws ReflectionException
     */
    private function command(string $service, ReflectionMethod $method, Command $command, string $place): CommandMethod
    {
        $parameters = [];
        $arguments = null;

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : '';

            if ($name !== CommandContext::class && !(class_exists($name) && $arguments === null)) {
                throw new InvalidSchema("{$place}: \${$parameter->name} is not known what to give, take one class of arguments and " . CommandContext::class . '.');
            }

            if ($name !== CommandContext::class) {
                /** @var class-string $name */
                $arguments = $name;
            }

            $parameters[] = $name !== CommandContext::class;
        }


        return new CommandMethod($command->name, $service, $method->name, $parameters, $arguments, $arguments === null ? [] : KeyArguments::of($arguments), $this->fieldTypes->returned($method), $command->anyVersion, $command->replaceable, $command->rejects, self::deprecated($method), $arguments === null ? [] : FileArguments::of($arguments), self::access($method));
    }

    /** @param class-string $class */
    private function type(string $class): RecordType
    {
        if (isset($this->types[$class])) {
            return $this->types[$class];
        }

        $reflection = new ReflectionClass($class);
        $type = ($reflection->getAttributes(Type::class)[0] ?? null)?->newInstance();
        $keys = [];
        $versions = [];
        $fields = [];
        $links = [];
        $hidden = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $this->named($class, $property->name);
            $one = ($property->getAttributes(One::class)[0] ?? null)?->newInstance();

            if ($property->getAttributes(Key::class) !== []) {
                $keys[] = $property;

                continue;
            }

            if ($this->fieldTypes->hides($property)) {
                $hidden[] = $property->name;
            }

            if ($one !== null) {
                $links[$property->name] = new Link($property->name, $one->class);

                continue;
            }

            $fields[$property->name] = $this->fieldTypes->of($property);

            if ($property->getAttributes(VersionAttribute::class) !== []) {
                $versions[] = new Version($property->name, $fields[$property->name]);
            }
        }

        if ($type === null || \count($keys) !== 1) {
            throw new InvalidSchema("{$class} must have #[Type] and exactly one field with #[Key].");
        }

        if (preg_match('/^[A-Za-z_]\w*$/D', $type->name) !== 1) {
            throw new InvalidSchema("{$class}: the type '{$type->name}' must be named with letters, digits and _.");
        }

        if (\count($versions) > 1) {
            throw new InvalidSchema("{$class} must have at most one field with #[Version].");
        }

        [$names, $nullable] = $this->fieldTypes->names($keys[0]);

        if ($nullable || !\in_array($names, [['int'], ['string']], true)) {
            throw new InvalidSchema("{$class}::\${$keys[0]->name}: a key is an int or a string, make a compound key one string.");
        }

        foreach ($reflection->getAttributes(Many::class) as $attribute) {
            $many = $attribute->newInstance();
            $this->named($class, $many->name);

            if (isset($fields[$many->name]) || isset($links[$many->name]) || $keys[0]->name === $many->name) {
                throw new InvalidSchema("{$class}: '{$many->name}' names both a list and another field.");
            }

            $links[$many->name] = new Link($many->name, $many->class, true, $many->paged);
        }

        foreach ($this->types as $other) {
            if ($other->name === $type->name) {
                throw new InvalidSchema("{$class} and {$other->class} have the same #[Type('{$type->name}')].");
            }
        }

        $record = $this->types[$class] = new RecordType($type->name, $class, $keys[0]->name, ['int'] === $names, $versions[0] ?? null, $fields, $links, $hidden);

        foreach ($links as $link) {
            $this->type($link->target);
        }

        return $record;
    }

    /** @param class-string $class */
    private function named(string $class, string $name): void
    {
        if (preg_match('/^[A-Za-z_]\w*$/D', $name) !== 1) {
            throw new InvalidSchema("{$class}: the field '{$name}' must be named with letters, digits and _.");
        }
    }

    /**
     * @param class-string $service
     */
    private function described(string $service, ReflectionMethod $method, bool $keys): Method
    {
        $place = "{$service}::{$method->name}()";
        $parameters = [];
        $arguments = null;

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : '';
            $taken = match (true) {
                $name === 'array' && $keys => Parameter::Keys,
                $name === Page::class => Parameter::Page,
                $name === Selection::class => Parameter::Selection,
                $name === Context::class => Parameter::Context,
                class_exists($name) => Parameter::Arguments,
                default => throw new InvalidSchema("{$place}: \${$parameter->name} is not known what to give, take a class of arguments, Page, Selection or Context."),
            };

            if (\in_array($taken, $parameters, true)) {
                throw new InvalidSchema("{$place}: \${$parameter->name} repeats what another parameter takes.");
            }

            if ($taken === Parameter::Arguments) {
                /** @var class-string $name */
                $arguments = $name;
            }

            $parameters[] = $taken;
        }

        if ($keys && !\in_array(Parameter::Keys, $parameters, true)) {
            throw new InvalidSchema("{$place} must take the array of keys.");
        }

        return new Method($service, $method->name, $parameters, $arguments, $this->result($method, $place, \in_array(Parameter::Page, $parameters, true)), self::deprecated($method), self::access($method));
    }

    private static function access(ReflectionMethod $method): Access
    {
        return new Access($method->getAttributes(ForGuests::class) !== [], ($method->getAttributes(Needs::class)[0] ?? null)?->newInstance()->right);
    }

    /** What is said of who may call a method must not be lost: it would be open, or closed, and nobody would know why. */
    private function checkAccess(ReflectionMethod $method, string $place): void
    {
        $access = self::access($method);
        $isRead = $method->getAttributes(Read::class) !== [] || $method->getAttributes(Lookup::class) !== [] || $method->getAttributes(ListOf::class) !== [];
        $isCommand = $method->getAttributes(Command::class) !== [];

        if ($access->isForGuests && ($isCommand || !$isRead)) {
            throw new InvalidSchema("{$place}: #[ForGuests] is for a method that reads; a guest gives no commands.");
        }

        if ($access->right === null) {
            return;
        }

        if ($access->isForGuests) {
            throw new InvalidSchema("{$place}: a guest has no rights, so choose #[ForGuests] or #[Needs].");
        }

        if (!$isRead && !$isCommand) {
            throw new InvalidSchema("{$place}: #[Needs] is for a method that reads or does a command.");
        }

        if (!is_subclass_of($access->right, Right::class)) {
            throw new InvalidSchema("{$place}: {$access->right} must be a class which implements " . Right::class . '.');
        }
    }

    /** The attribute is of PHP 8.4, but may be written before. */
    private static function deprecated(ReflectionMethod $method): bool
    {
        return $method->getAttributes('Deprecated') !== [];
    }

    private function result(ReflectionMethod $method, string $place, bool $page): Result
    {
        $name = (string) $method->getReturnType();

        if ($name === Slice::class) {
            return $page ? Result::Slice : throw new InvalidSchema("{$place} returns Slice, so it must take Page.");
        }

        if (\in_array($name, ['array', 'iterable'], true)) {
            return Result::Records;
        }

        if (!isset($this->types[ltrim($name, '?')]) || $page) {
            throw new InvalidSchema("{$place} must return a record, an array or an iterable of records, or take Page and return Slice.");
        }

        return Result::One;
    }

    private function check(): void
    {
        foreach ($this->types as $class => $type) {
            foreach ($type->links as $link) {
                if ($link->many && !isset($this->lists[$class][$link->name])) {
                    throw new InvalidSchema("{$class}: nothing gives the list '{$link->name}', add a method with #[ListOf({$this->short($class)}::class, '{$link->name}')].");
                }

                if (!$link->many && !isset($this->lookups[$link->target])) {
                    throw new InvalidSchema("{$class}::\${$link->name}: nothing finds {$link->target}, add a method with #[Lookup({$this->short($link->target)}::class)].");
                }
            }
        }
    }

    private function checkCommands(): void
    {
        foreach ($this->commands as $command) {
            foreach ($command->keys as $key) {
                $type = $this->type($key->class);

                if ($key->role !== KeyRole::Mentioned && $type->version !== null && !isset($this->lookups[$key->class])) {
                    throw new InvalidSchema("{$command->arguments}::\${$key->name}: nothing finds {$key->class} to compare its #[Version], add a method with #[Lookup({$this->short($key->class)}::class)].");
                }
            }
        }
    }

    private function short(string $class): string
    {
        $parts = explode('\\', $class);

        return $parts[\count($parts) - 1];
    }
}
