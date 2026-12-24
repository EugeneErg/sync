<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use DateTimeImmutable;
use EugeneErg\Sync\Attributes\Field;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version;
use EugeneErg\Sync\Reading\Hidden;

#[Type('good')]
#[Many('notes', NoteView::class, paged: true)]
#[Many('parts', self::class)]
final readonly class GoodView
{
    public function __construct(
        #[Key]
        public int $id,
        #[Version]
        #[Field('decimal')]
        public string $stamp,
        #[One(MakerView::class)]
        public Hidden|string|null $maker,
        #[One(self::class)]
        public ?int $next,
        public State $state,
        public ?State $wasState,
        public Size $size,
        public ?Size $box,
        public Old\Size $oldSize,
        public DateTimeImmutable $addedAt,
        #[Field('date')]
        public ?DateTimeImmutable $day,
        public Hidden|int $cost,
        #[Field('json')]
        public mixed $extra,
    ) {}
}
