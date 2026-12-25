<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Album;

/** One inside of another without an end is no reason to look for files forever. */
final readonly class Looped
{
    public function __construct(public ?Mirror $mirror = null, public ?self $self = null) {}
}
