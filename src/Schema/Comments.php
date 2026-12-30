<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;

/**
 * What the project says of its classes to people: the first paragraph of a comment.
 *
 * @internal
 */
final readonly class Comments
{
    /**
     * @param class-string $class
     *
     * @throws ReflectionException
     */
    public static function ofClass(string $class): ?string
    {
        return self::first((new ReflectionClass($class))->getDocComment());
    }

    /**
     * @param class-string $class
     *
     * @throws ReflectionException
     */
    public static function ofMethod(string $class, string $name): ?string
    {
        return self::first((new ReflectionMethod($class, $name))->getDocComment());
    }

    /**
     * What stands over the property, or beside its name in the comment of the constructor.
     *
     * @param class-string $class
     *
     * @throws ReflectionException
     */
    public static function ofProperty(string $class, string $name): ?string
    {
        if (!property_exists($class, $name)) {
            return null; // the hydrator of the project has given it another name
        }

        $property = new ReflectionProperty($class, $name);
        $own = self::first($property->getDocComment());

        if ($own !== null || !$property->isPromoted()) {
            return $own;
        }

        $told = preg_filter("/^@param [^$]*\\\${$name}\\b /", '', self::parts($property->getDeclaringClass()->getMethod('__construct')->getDocComment()));

        return array_values($told)[0] ?? null;
    }

    private static function first(false|string $comment): ?string
    {
        $first = self::parts($comment)[0];

        return $first === '' || str_starts_with($first, '@') ? null : $first;
    }

    /** @return non-empty-list<string> the paragraphs and the tags, each in one line */
    private static function parts(false|string|null $comment): array
    {
        $lines = preg_replace(['~^\s*(/\*\*|\*(?!/))|\s*\*/$|\s+$~', '~\{@\w+\s+([^}]*)\}~'], ['', '$1'], explode("\n", (string) $comment));
        $parts = explode("\n\n", str_replace("\n @", "\n\n@", implode("\n", $lines)));

        return preg_replace('/\s+/', ' ', array_map(trim(...), $parts));
    }
}
