<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Commands;

use Closure;

/**
 * A command which has got its outcome.
 *
 * @internal
 */
final readonly class Performed
{
    /**
     * @param array<string, mixed>   $outcome    for the client
     * @param list<string>           $topics     the hashes of the topics to signal about
     * @param list<Closure(): mixed> $afterwards
     */
    public function __construct(public array $outcome, public array $topics = [], public array $afterwards = []) {}
}
