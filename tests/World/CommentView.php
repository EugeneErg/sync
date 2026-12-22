<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;

#[Type('comment')]
#[Many('replies', self::class, paged: true)]
final readonly class CommentView
{
    public function __construct(#[Key] public int $id, public string $text, #[One(self::class)] public ?int $parent) {}
}
