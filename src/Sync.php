<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\Instances;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Contracts\Transactions;
use EugeneErg\Sync\Contracts\Unauthenticated;
use EugeneErg\Sync\Reading\Calls;
use EugeneErg\Sync\Reading\Reader;
use EugeneErg\Sync\Schema\Schema;
use JsonException;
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

    /**
     * @param string $secret hides the names of the topics, at least 16 bytes
     * @param string $path   where the requests come to
     * @param bool   $debug  tells the front why a method of the project failed; never on a public server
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
        ?Transactions $transactions = null,
        ?Marks $marks = null,
        LoggerInterface $logger = new NullLogger(),
        private Limits $limits = new Limits(),
        private string $path = '/sync',
        bool $debug = false,
    ) {
        $this->reader = new Reader(
            $schema,
            new Calls($instances, $hydrator, $transactions, $logger, $debug),
            new Topics($secret),
            $limits,
            $transactions,
            $marks,
        );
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
        if ($request->getUri()->getPath() !== "{$this->path}/read") {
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

            return $this->json(200, 'application/json', $this->reader->read($this->body($request->getBody()), $account));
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
