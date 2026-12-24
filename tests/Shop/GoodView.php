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

/**
 * What is sold in the shop,
 * and what has been.
 *
 * Internal: see {@see Shop}.
 */
#[Type('good')]
#[Many('notes', NoteView::class, paged: true)]
#[Many('parts', self::class)]
final readonly class GoodView
{
    /**
     * @param Size                   $size how much place it takes
     *                                     on a shelf
     * @param null|DateTimeImmutable $day  when it is sold
     *
     * It is not of the day
     */
    public function __construct(
        #[Key]
        public int $id,
        #[Version]
        #[Field('decimal')]
        public string $stamp,
        #[One(MakerView::class)]
        public Hidden|string|null $maker,
        /** What is bought after it, see {@see GoodView::$parts}. */
        #[One(self::class)]
        public ?int $next,
        /** @var State is not told: only a tag */
        public State $state,
        public ?State $wasState,
        public Size $size,
        public ?Size $box,
        public Old\Size $oldSize,
        public DateTimeImmutable $addedAt,
        #[Field('date')]
        public ?DateTimeImmutable $day,
        public Hidden|int $cost,
        /** Anything */
        #[Field('json')]
        public mixed $extra,
    ) {}
}
