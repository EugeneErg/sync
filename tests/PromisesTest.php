<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use SplFileInfo;
use UnexpectedValueException;

/**
 * A class is promised to those who use the library only on purpose: a new one is either here or @internal.
 *
 * @internal
 */
#[CoversNothing]
final class PromisesTest extends TestCase
{
    private const array PROMISED = [
        'Account',
        'Attributes\Command',
        'Attributes\Field',
        'Attributes\File',
        'Attributes\ForGuests',
        'Attributes\Key',
        'Attributes\KeyOf',
        'Attributes\ListOf',
        'Attributes\Lookup',
        'Attributes\Many',
        'Attributes\Needs',
        'Attributes\NewKey',
        'Attributes\One',
        'Attributes\Read',
        'Attributes\Type',
        'Attributes\Version',
        'Commands\CommandId',
        'Commands\Context',
        'Commands\Entry',
        'Commands\Rejected',
        'Commands\TempId',
        'Contracts\Accounts',
        'Contracts\Describer',
        'Contracts\Files',
        'Contracts\Hydrator',
        'Contracts\Instances',
        'Contracts\InvalidArguments',
        'Contracts\Journal',
        'Contracts\Marks',
        'Contracts\Right',
        'Contracts\SignalSender',
        'Contracts\Unauthenticated',
        'Contracts\UnitOfWork',
        'Contracts\Violation',
        'Limits',
        'Problem',
        'Reading\Context',
        'Reading\Denied',
        'Reading\ErrorCode',
        'Reading\Fingerprint',
        'Reading\Hidden',
        'Reading\Lazy',
        'Reading\Page',
        'Reading\ReadError',
        'Reading\Slice',
        'Schema\Compiler',
        'Schema\Documentation',
        'Schema\InvalidSchema',
        'Schema\Schema',
        'Signals',
        'SimpleHydrator',
        'Sync',
        'Testing\Done',
        'Testing\Front',
        'Testing\Heard',
        'Testing\JournalPromises',
        'Topics',
    ];

    /** @throws UnexpectedValueException */
    public function testOnlyTheseClassesArePromised(): void
    {
        $promised = [];
        $folder = \dirname(__DIR__) . '/src/';

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = strtr(substr($file->getPathname(), \strlen($folder), -4), '/', '\\');

            /** @var class-string $class */
            $class = "EugeneErg\\Sync\\{$name}";

            if (!str_contains((string) (new ReflectionClass($class))->getDocComment(), '@internal')) {
                $promised[] = $name;
            }
        }

        sort($promised);
        self::assertSame(self::PROMISED, $promised);
    }

    public function testTheyGiveAndTakeOnlyWhatIsPromised(): void
    {
        $wrong = [];

        foreach (self::PROMISED as $name) {
            /** @var class-string $class */
            $class = "EugeneErg\\Sync\\{$name}";
            $of = new ReflectionClass($class);
            $types = array_map(static fn(ReflectionProperty $property): ?ReflectionType => $property->getType(), $of->getProperties(ReflectionProperty::IS_PUBLIC));

            foreach ($of->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (!str_contains((string) $method->getDocComment(), '@internal')) {
                    $types = [...$types, $method->getReturnType(), ...array_map(static fn(ReflectionParameter $parameter): ?ReflectionType => $parameter->getType(), $method->getParameters())];
                }
            }

            foreach ($types as $type) {
                foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $one) {
                    $told = $one instanceof ReflectionNamedType ? $one->getName() : '';

                    if ((class_exists($told) || interface_exists($told)) && str_contains((string) (new ReflectionClass($told))->getDocComment(), '@internal')) {
                        $wrong[] = "{$name}: {$told}";
                    }
                }
            }
        }

        self::assertSame([], $wrong);
    }
}
