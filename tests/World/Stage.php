<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Commands\Handler;
use EugeneErg\Sync\Commands\Keys;
use EugeneErg\Sync\Commands\Runner;
use EugeneErg\Sync\Commands\Versions;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Malformed;
use EugeneErg\Sync\Reading\Calls;
use EugeneErg\Sync\Reading\Reader;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\KeyedHydrator;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Topics;
use JsonException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionException;
use stdClass;

/** The world behind a reader, as a client sees it. */
final readonly class Stage
{
    public const string SECRET = 'protocol-tests-secret';

    public World $world;
    public Memory $marks;
    public Desk $desk;
    public Office $office;
    public Bell $signals;
    private Runner $runner;
    private Reader $reader;

    /** @throws ReflectionException */
    public function __construct(
        Data $data,
        Limits $limits = new Limits(),
        LoggerInterface $logger = new NullLogger(),
        ?UnitOfWork $work = null,
        bool $marked = true,
        bool $debug = false,
        bool $journaled = false,
    ) {
        $this->world = new World($data);
        $this->desk = new Desk($data);
        $this->office = new Office($data);
        $this->signals = new Bell();
        $this->marks = new Memory();
        $schema = Compiler::compile([World::class, Desk::class]);
        $services = new Services([$this->world, $this->desk]);
        $calls = new Calls($services, new KeyedHydrator(new SimpleHydrator()), $work, $logger, $debug);
        $topics = new Topics(self::SECRET);
        $this->reader = new Reader($schema, $calls, $topics, $limits, $work, $marked ? $this->marks : null, $journaled ? $this->office : null);
        $keys = new Keys($schema, $this->office);
        $versions = new Versions($schema, $calls, $limits, $this->office);
        $handler = new Handler($schema, $services, new KeyedHydrator(new SimpleHydrator()), $this->office, $this->office, $keys, $versions, $topics, $logger, $debug);
        $this->runner = new Runner($handler, $keys, $this->office, $this->signals, $logger, $limits, $debug);
    }

    /**
     * @throws JsonException
     * @throws Malformed
     */
    public function read(mixed $request, string $user = 'anna'): stdClass
    {
        $request = json_decode(json_encode($request, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        $answer = $this->reader->read($request instanceof stdClass ? $request : new stdClass(), new Account($user, $user));
        $answer = json_decode(json_encode($answer, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), flags: JSON_THROW_ON_ERROR);

        return $answer instanceof stdClass ? $answer : new stdClass();
    }

    /**
     * Sends commands.
     *
     * @throws JsonException
     * @throws Malformed
     */
    public function command(mixed $request, string $user = 'anna'): stdClass
    {
        $request = json_decode(json_encode($request, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        $answer = $this->runner->run($request instanceof stdClass ? $request : new stdClass(), new Account($user, $user));
        $answer = json_decode(json_encode($answer, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), flags: JSON_THROW_ON_ERROR);

        return $answer instanceof stdClass ? $answer : new stdClass();
    }

    /**
     * Asks for one portion.
     *
     * @param array<string, mixed> $portion
     *
     * @throws JsonException
     * @throws Malformed
     */
    public function portion(array $portion, string $user = 'anna'): stdClass
    {
        $reads = $this->read(['reads' => ['p' => $portion]], $user)->reads;
        $answer = $reads instanceof stdClass ? $reads->p : null;

        return $answer instanceof stdClass ? $answer : new stdClass();
    }

    /** @throws JsonException */
    public static function data(): Data
    {
        $tables = [];

        foreach (self::file('world.json') as $table => $rows) {
            foreach ($rows instanceof stdClass ? get_object_vars($rows) : [] as $key => $row) {
                $tables[$table][$key] = $row instanceof stdClass ? self::fields($row) : [];
            }
        }

        return new Data($tables);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public static function file(string $name): array
    {
        $content = json_decode((string) file_get_contents(__DIR__ . "/../../protocol/{$name}"), flags: JSON_THROW_ON_ERROR);

        return $content instanceof stdClass ? self::fields($content) : [];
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
}
