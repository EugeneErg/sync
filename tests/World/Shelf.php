<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Key;

/** A record of the library: its keys are texts, even when they look like numbers. */
#[Type('shelf')]
#[Many('shelves', self::class)]
#[Many('pages', self::class, paged: true)]
#[Many('boxes', Box::class)]
final readonly class Shelf
{
    public function __construct(
        #[Key]
        public string $id,
        #[One(self::class)]
        public ?string $next = null,
        #[One(Box::class)]
        public ?string $box = null,
        public string $name = '',
        public string $note = '',
    ) {}
}
