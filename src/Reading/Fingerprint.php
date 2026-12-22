<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/** The hashes of an answered portion: enough to tell what has changed since. */
final readonly class Fingerprint
{
    /**
     * @param string                $scope   the user, the read, its arguments, its selection and the schema
     * @param string                $root    the hash of the top level
     * @param string                $tail    the hash of the topics, the end and more
     * @param array<string, string> $records the hash of every record, by "type:key"
     */
    public function __construct(
        public string $scope,
        public string $root,
        public string $tail,
        public array $records,
    ) {}
}
