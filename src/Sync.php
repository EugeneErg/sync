<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use EugeneErg\Sync\Commands\Files as FilesOfCommands;
use EugeneErg\Sync\Commands\Handler;
use EugeneErg\Sync\Commands\Keys;
use EugeneErg\Sync\Commands\Runner;
use EugeneErg\Sync\Commands\Versions;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Files;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\Instances;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Contracts\Unauthenticated;
use EugeneErg\Sync\Reading\Calls;
use EugeneErg\Sync\Reading\Reader;
use EugeneErg\Sync\Schema\Schema;
use JsonException;
use LogicException;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use SensitiveParameter;
use stdClass;

/** Answers the requests of the protocol. */
final readonly class Sync implements RequestHandlerInterface
{
    public const string PROTOCOL = '1';

    /** Data as deep as JSON allows still fits into an answer. */
    private const int DEPTH = 1024;

    private Reader $reader;
    private ?Runner $runner;

    /**
     * @param null|Journal $journal the commands need it together with $work
     * @param string       $secret  hides the names of the topics, at least 16 bytes
     * @param string       $path    where the requests come to
     * @param bool         $debug   tells the front why a method of the project failed; never on a public server
     */
    public function __construct(
        Schema $schema,
        private Accounts $accounts,
        Instances $instances,
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
        #[SensitiveParameter]
        string $secret,
        Hydrator $hydrator = new SimpleHydrator(),
        ?UnitOfWork $work = null,
        ?Marks $marks = null,
        ?Journal $journal = null,
        ?SignalSender $signals = null,
        LoggerInterface $logger = new NullLogger(),
        private Limits $limits = new Limits(),
        private string $path = '/sync',
        bool $debug = false,
        ?Files $files = null,
    ) {
        foreach ($files === null ? $schema->commands : [] as $command) {
            if ($command->files !== []) {
                throw new LogicException("The command '{$command->name}' takes a file, and there are no Files to find it.");
            }
        }

        $hydrator = new KeyedHydrator($hydrator);
        $calls = new Calls($instances, $hydrator, $work, $logger, $debug);
        $topics = new Topics($secret);
        $this->reader = new Reader($schema, $calls, $topics, $limits, $work, $marks, $journal);

        if ($work === null || $journal === null) {
            $this->runner = $schema->commands === [] && $journal === null
                ? null
                : throw new LogicException('The commands need both a Journal and the UnitOfWork which keeps it together with the data: without them a repeated command would be done twice.');

            return;
        }

        $keys = new Keys($schema, $journal);
        $versions = new Versions($schema, $calls, $limits, $journal);
        $handler = new Handler($schema, $instances, $hydrator, $work, $journal, $keys, $versions, $topics, $logger, $debug, new FilesOfCommands($files));
        $this->runner = new Runner($handler, $keys, $work, $signals, $logger, $limits, $debug);
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->answer($request);
        } catch (Problem $problem) {
            return $this->json($problem->status, 'application/problem+json', [
                'type' => 'about:blank',
                'status' => $problem->status,
                'code' => $problem->problem,
                'detail' => $problem->getMessage(),
            ]);
        }
    }

    /** @throws Problem */
    private function answer(ServerRequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();

        if ($path !== "{$this->path}/read" && ($this->runner === null || $path !== "{$this->path}/commands")) {
            throw new Problem(404, 'not_found', 'There is nothing here.');
        }

        if ($request->getMethod() !== 'POST') {
            throw new Problem(405, 'method_not_allowed', 'Send it by POST.');
        }

        $protocol = $request->getHeaderLine('Sync-Protocol');

        if ($protocol !== self::PROTOCOL) {
            throw $protocol === ''
                ? new Problem(400, 'protocol_missing', 'The header Sync-Protocol is required.')
                : new Problem(400, 'protocol_unsupported', 'This server speaks the protocol ' . self::PROTOCOL . '.');
        }

        try {
            $account = $this->accounts->current($request);


            if ($this->runner === null || $path === "{$this->path}/read") {
                return $this->json(200, 'application/json', $this->reader->read($this->body($request->getBody()), $account));
            }

            return $this->json(200, 'application/json', $this->runner->run($this->body($request->getBody()), $account ?? throw new Unauthenticated()));
        } catch (Unauthenticated $exception) {
            throw new Problem(401, 'unauthenticated', 'Sign in first.', $exception);
        } catch (Malformed $exception) {
            throw new Problem(400, 'malformed', $exception->getMessage(), $exception);
        }
    }

    /**
     * @throws Malformed
     * @throws Problem
     */
    private function body(StreamInterface $stream): stdClass
    {
        try {
            $text = '';

            while (!$stream->eof() && \strlen($text) <= $this->limits->body) {
                $text .= $stream->read($this->limits->body);
            }
        } catch (RuntimeException $exception) {
            throw new Malformed('The body cannot be read.', previous: $exception);
        }

        if (\strlen($text) > $this->limits->body) {
            throw new Problem(413, 'too_large', "The body is larger than {$this->limits->body} bytes.");
        }

        try {
            $body = json_decode($text, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new Malformed('The body is not JSON: ' . $exception->getMessage(), previous: $exception);
        }

        return $body instanceof stdClass ? $body : throw new Malformed('The body must be an object.');
    }

    /** @param array<string, mixed> $body */
    private function json(int $status, string $type, array $body): ResponseInterface
    {
        // every value was already written once to count its hash, or is a text of ours
        $text = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE, self::DEPTH);

        return $this->responses->createResponse($status)
            ->withHeader('Content-Type', $type)
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streams->createStream($text))
        ;
    }
}
