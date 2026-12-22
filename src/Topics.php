<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

use InvalidArgumentException;
use SensitiveParameter;

/** What a topic is called outside: its name stays a secret of the server. */
final readonly class Topics
{
    public function __construct(#[SensitiveParameter] private string $secret)
    {
        if (\strlen($secret) < 16) {
            throw new InvalidArgumentException('The secret must be at least 16 bytes long.');
        }
    }

    public function hash(string $topic): string
    {
        return rtrim(strtr(base64_encode(substr(hash_hmac('sha256', $topic, $this->secret, true), 0, 16)), '+/', '-_'), '=');
    }

    /** The topic of one client: it hears there that its commands have ended. No topic of a project can be the same. */
    public function own(string $account, string $client): string
    {
        return $this->hash("\0{$client}:{$account}");
    }

    /**
     * @param array<string> $topics
     *
     * @return list<string> in the order which does not depend on the order of the calls
     */
    public function hashes(array $topics): array
    {
        $hashes = array_map($this->hash(...), $topics);
        sort($hashes, SORT_STRING);

        return $hashes;
    }
}
