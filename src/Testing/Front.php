<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Testing;

use EugeneErg\Sync\Commands\Rejected;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Problem;
use EugeneErg\Sync\Reading\ErrorCode;
use EugeneErg\Sync\Reading\ReadError;
use EugeneErg\Sync\Sync;
use JsonException;
use LogicException;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Random\RandomException;
use RuntimeException;

/**
 * A front for the tests of an application: it asks as the client in a browser does, one thing at a time, and gives back
 * plain arrays. Two of them are two users who do not know of each other.
 */
final class Front
{
    private readonly string $client;
    private int $sent = 0;

    /** @var array<string, array{t: string, k: string, version: mixed, since: int}> what the user has seen last */
    private array $seen = [];

    /**
     * @param RequestHandlerInterface                              $site    the whole application, or Sync itself
     * @param array<string, string>                                $headers of every request, "Authorization" for example
     * @param ServerRequestFactoryInterface&StreamFactoryInterface $factory of PSR-17
     *
     * @throws RandomException
     */
    public function __construct(
        private readonly RequestHandlerInterface $site,
        private readonly ServerRequestFactoryInterface&StreamFactoryInterface $factory,
        private readonly array $headers = [],
        private readonly string $path = '/sync',
    ) {
        $this->client = bin2hex(random_bytes(15));
    }

    /**
     * @param array<mixed>         $select as ['$key', 'title', 'author' => ['name']]
     * @param array<string, mixed> $args
     *
     * @return list<array<string, mixed>> exactly what was selected; a hidden field is not there
     *
     * @throws JsonException
     * @throws Problem       when the whole request is refused
     * @throws ReadError
     */
    public function list(string $name, array $select, array $args = [], ?int $size = null): array
    {
        $records = $this->read($name, $select, $args, $size === null ? [] : ['page' => ['size' => $size]]);

        return \is_array($records) && array_is_list($records) ? $records : throw new LogicException("'{$name}' gives one record, take it by one().");
    }

    /**
     * @param array<mixed>         $select as ['$key', 'title', 'author' => ['name']]
     * @param array<string, mixed> $args
     *
     * @return null|array<string, mixed> null when there is no such record for this user
     *
     * @throws JsonException
     * @throws Problem       when the whole request is refused
     * @throws ReadError
     */
    public function one(string $name, array $select, array $args = []): ?array
    {
        $record = $this->read($name, $select, $args, []);

        return $record === null || $record === [] || !array_is_list($record) ? $record : throw new LogicException("'{$name}' gives a list, take it by list().");
    }

    /**
     * Gives a command. If somebody else has changed the record since this front read it, the command is refused.
     *
     * @param array<string, mixed> $args
     *
     * @throws JsonException
     * @throws Problem          when the whole request is refused
     * @throws Rejected
     * @throws RuntimeException when the command has failed: the reason is in the log of the server
     */
    public function run(string $name, array $args = []): Done
    {
        $seen = [];

        foreach ($this->seen as ['t' => $type, 'k' => $key, 'version' => $version, 'since' => $since]) {
            $seen[] = ['t' => $type, 'k' => $key, 'version' => $version, 'own' => $since < $this->sent ? range($since + 1, $this->sent) : []];
        }

        $answer = $this->ask('commands', ['client' => $this->client, 'commands' => [
            ['seq' => ++$this->sent, 'name' => $name, 'args' => (object) $args, 'seen' => $seen],
        ]]);
        $outcome = self::in($answer, 'outcomes', 0);

        if (!\is_array($outcome)) {
            throw new RuntimeException("'{$name}' has failed: " . self::text($answer, 'failed', 0, 'error', 'detail'));
        }

        if (self::in($outcome, 'status') !== 'done') {
            throw new Rejected(self::text($outcome, 'error', 'code'), self::text($outcome, 'error', 'detail'), self::violations($outcome));
        }

        $ids = self::in($outcome, 'ids');

        return new Done(self::in($outcome, 'result'), \is_array($ids) ? $ids : []);
    }

    /**
     * For the tests of what must be refused.
     *
     * @param array<string, mixed> $args
     *
     * @return Rejected why: $reason is the code, $violations are the wrong arguments
     *
     * @throws JsonException
     * @throws Problem          when the whole request is refused
     * @throws RuntimeException when the command has failed: the reason is in the log of the server
     */
    public function refusal(string $name, array $args = []): Rejected
    {
        try {
            $this->run($name, $args);
        } catch (Rejected $rejected) {
            return $rejected;
        }

        throw new LogicException("'{$name}' is done, and not refused.");
    }

    /**
     * Brings a file whole, by tus. Where the files are brought is not told by sync.
     *
     * @return string the name of the file, for a command
     *
     * @throws RandomException
     * @throws RuntimeException when it is not taken
     */
    public function file(string $content, string $path = '/files'): string
    {
        $name = 'file_' . bin2hex(random_bytes(11));
        $response = $this->site->handle($this->request($path, $content)
            ->withHeader('Content-Type', 'application/offset+octet-stream')
            ->withHeader('Tus-Resumable', '1.0.0')
            ->withHeader('Upload-Length', (string) \strlen($content))
            ->withHeader('Upload-Metadata', 'name ' . base64_encode($name)));

        return $response->getStatusCode() === 201 ? $name : throw new RuntimeException("The file is not taken: {$response->getStatusCode()} {$response->getBody()}");
    }

    /**
     * @return string the temporary id of a record to be created
     *
     * @throws RandomException
     */
    public static function newId(): string
    {
        return 'tmp_' . bin2hex(random_bytes(11));
    }

    /**
     * @param array<mixed>         $select
     * @param array<string, mixed> $args
     * @param array<string, mixed> $page
     *
     * @return null|array<string, mixed>|list<array<string, mixed>>
     *
     * @throws JsonException
     * @throws Problem
     * @throws ReadError
     */
    private function read(string $name, array $select, array $args, array $page): ?array
    {
        $select = self::selected($select);
        $answer = $this->ask('read', ['reads' => ['it' => ['name' => $name, 'args' => (object) $args, 'select' => self::asked($select), ...$page]]]);
        $portion = self::in($answer, 'reads', 'it');

        if (self::in($portion, 'kind') === 'error') {
            throw new ReadError(ErrorCode::from(self::text($portion, 'error', 'code')), self::text($portion, 'error', 'detail'), self::violations($portion));
        }

        $refs = self::in($portion, 'refs');
        $refs = \is_array($refs) ? $refs : [];
        $this->remember($refs, self::names($select));

        return self::linked(self::in($portion, 'root'), $select, $refs);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws JsonException
     * @throws Problem
     */
    private function ask(string $address, array $body): mixed
    {
        $response = $this->site->handle($this->request("{$this->path}/{$address}", json_encode($body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Sync-Protocol', Sync::PROTOCOL));
        $text = (string) $response->getBody();

        if ($response->getStatusCode() !== 200) {
            $problem = json_decode($text, true);

            throw new Problem($response->getStatusCode(), self::text($problem, 'code'), self::text($problem, 'detail'));
        }

        return json_decode($text, true, flags: JSON_THROW_ON_ERROR);
    }

    private function request(string $path, string $body): ServerRequestInterface
    {
        $request = $this->factory->createServerRequest('POST', $path)->withBody($this->factory->createStream($body));

        foreach ($this->headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    /**
     * @param array<mixed>  $refs
     * @param array<string> $names all that was selected: the first field that was not is the version
     */
    private function remember(array $refs, array $names): void
    {
        foreach ($refs as $ref) {
            [$type, $key, $values] = [self::in($ref, 't'), self::in($ref, 'k'), self::in($ref, 'v')];
            $field = \is_array($values) ? array_key_first($values) : null;

            if (\is_string($type) && \is_string($key) && $field !== null && !\in_array($field, $names, true)) {
                $this->seen["{$type}:{$key}"] = ['t' => $type, 'k' => $key, 'version' => self::in($values, $field), 'since' => $this->sent];
            }
        }
    }

    /**
     * @param array<mixed> $select
     *
     * @return array<string, null|array<mixed>> null for a field, what is selected of it for a link
     */
    private static function selected(array $select): array
    {
        $selected = [];

        foreach ($select as $name => $what) {
            if (\is_string($name) && \is_array($what)) {
                $selected[$name] = self::selected($what);
            } elseif (\is_string($what) && \is_int($name)) {
                $selected[$what] = null;
            } else {
                throw new LogicException("Select fields by their names, and links as 'author' => ['name'].");
            }
        }

        return $selected;
    }

    /**
     * @param array<mixed> $select
     *
     * @return object as the protocol has it
     */
    private static function asked(array $select): object
    {
        unset($select['$key']);

        return (object) array_map(static fn(mixed $what): mixed => \is_array($what) ? ['select' => self::asked($what)] : true, $select);
    }

    /**
     * @param array<mixed> $select
     *
     * @return list<string>
     */
    private static function names(array $select): array
    {
        $names = [];

        foreach ($select as $name => $what) {
            $names = [...$names, (string) $name, ...(\is_array($what) ? self::names($what) : [])];
        }

        return $names;
    }

    /**
     * @param array<mixed> $select
     * @param array<mixed> $refs
     *
     * @return null|array<string, mixed>|list<array<string, mixed>>
     */
    private static function linked(mixed $link, array $select, array $refs): ?array
    {
        if (!\is_array($link)) {
            return null;
        }

        $items = $link['items'] ?? $link;

        if (\is_array($items) && array_is_list($items)) {
            return array_map(static fn(mixed $item): array => self::record($item, $select, $refs), $items);
        }

        return self::record($link, $select, $refs);
    }

    /**
     * @param array<mixed> $select
     * @param array<mixed> $refs
     *
     * @return array<string, mixed>
     */
    private static function record(mixed $link, array $select, array $refs): array
    {
        $ref = self::pointed($link, $refs);
        $values = self::in($ref, 'v');
        $values = \is_array($values) ? $values : [];
        $record = [];

        foreach ($select as $name => $what) {
            if ($name === '$key') {
                $record[$name] = self::in($ref, 'k');
            } elseif (\array_key_exists($name, $values)) {
                $record[(string) $name] = \is_array($what) ? self::linked($values[$name], $what, $refs) : self::plain($values[$name], $refs);
            }
        }

        return $record;
    }

    /**
     * A value without the marks of the protocol: a repeated one is only pointed at, and "$" of the data itself is written
     * twice.
     *
     * @param array<mixed> $refs
     */
    private static function plain(mixed $value, array $refs): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        $key = \count($value) === 1 ? (string) array_key_first($value) : '';

        if ($key === '$') {
            return self::plain(self::in(self::pointed($value, $refs), 'v'), $refs);
        }

        if ($key !== '' && trim($key, '$') === '') {
            return [substr($key, 1) => self::plain(self::in($value, $key), $refs)];
        }

        return array_map(static fn(mixed $one): mixed => self::plain($one, $refs), $value);
    }

    /** @param array<mixed> $refs */
    private static function pointed(mixed $link, array $refs): mixed
    {
        $number = self::in($link, '$');

        return \is_int($number) ? $refs[$number] ?? null : null;
    }

    /** @return list<Violation> */
    private static function violations(mixed $refused): array
    {
        $errors = self::in($refused, 'error', 'errors');

        return array_map(
            static fn(mixed $error): Violation => new Violation(self::text($error, 'pointer'), self::text($error, 'code'), self::text($error, 'detail')),
            \is_array($errors) ? array_values($errors) : [],
        );
    }

    private static function text(mixed $data, int|string ...$path): string
    {
        $text = self::in($data, ...$path);

        return \is_string($text) ? $text : '';
    }

    private static function in(mixed $data, int|string ...$path): mixed
    {
        foreach ($path as $step) {
            $data = \is_array($data) ? $data[$step] ?? null : null;
        }

        return $data;
    }
}
