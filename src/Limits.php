<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

final readonly class Limits
{
    /**
     * @param positive-int $body     bytes in the body of a request
     * @param positive-int $portions portions in a request
     * @param positive-int $page     the size of a page when the front names none
     * @param positive-int $maxPage  the largest page
     * @param positive-int $records  records in an answer
     * @param positive-int $calls    calls of #[Lookup] and #[ListOf] in a request
     * @param positive-int $list     records in a list without pages
     * @param positive-int $lookup   keys in one call of #[Lookup]
     * @param positive-int $mark     seconds a mark is kept
     * @param positive-int $commands commands in a request
     */
    public function __construct(
        public int $body = 1_048_576,
        public int $portions = 50,
        public int $page = 50,
        public int $maxPage = 200,
        public int $records = 10_000,
        public int $calls = 500,
        public int $list = 100,
        public int $lookup = 500,
        public int $mark = 86_400,
        public int $commands = 100,
    ) {}
}
