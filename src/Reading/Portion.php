<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Schema\ReadMethod;
use SplObjectStorage;

/**
 * One record or one page of a list, being gathered for the answer.
 *
 * @internal
 */
final class Portion
{
    /** @var null|list<Ref>|Ref */
    public array|Ref|null $root = null;
    public ?string $end = null;
    public bool $more = false;
    public ?ReadError $error = null;

    /** @var array<string, Record> */
    public array $records = [];

    /** @var array<string, string> */
    public array $topics = [];

    /** @var SplObjectStorage<LinkChoice, int> how many records a tree may still take */
    public SplObjectStorage $left;

    /** @var array<string, array<int, int>> what has been opened with which choice */
    private array $opened = [];

    /**
     * @param null|ReadMethod      $read      null for the built-in read of one record
     * @param array<string, mixed> $arguments
     */
    public function __construct(
        public readonly ?ReadMethod $read,
        public readonly array $arguments,
        public readonly Choice $choice,
        public readonly ?Page $page,
        public readonly ?string $mark,
        public readonly string $scope,
    ) {
        $this->left = new SplObjectStorage();
    }

    /** Whether the record has not been opened with this choice yet; it is from now on. */
    public function open(string $id, Choice $choice): bool
    {
        $number = spl_object_id($choice);

        if (isset($this->opened[$id][$number])) {
            return false;
        }

        $this->opened[$id][$number] = $number;

        return true;
    }

    public function isOpened(string $id, Choice $choice): bool
    {
        return isset($this->opened[$id][spl_object_id($choice)]);
    }

    /** @param list<string> $topics */
    public function follow(array $topics): void
    {
        foreach ($topics as $topic) {
            $this->topics[$topic] = $topic;
        }
    }

    public function fail(ReadError $error): void
    {
        $this->error ??= $error;
    }
}
