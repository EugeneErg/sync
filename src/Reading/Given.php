<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * What a method of the project returned and the topics it named; who uses the one follows the others.
 *
 * @internal
 */
final readonly class Given
{
    /**
     * @template T
     *
     * @param T            $result
     * @param list<string> $topics
     */
    public function __construct(public mixed $result, public array $topics) {}
}
