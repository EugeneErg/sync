<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\NewKey;

final readonly class MoveGoods
{
    /**
     * @param list<int> $goods those that go
     * @param int       $count how many of each
     */
    public function __construct(
        #[KeyOf(GoodView::class)]
        public array $goods,
        #[KeyOf(MakerView::class, reference: true)]
        public string $to,
        #[NewKey(NoteView::class)]
        public string $note,
        #[NewKey(MakerView::class, fromClient: true)]
        public string $maker,
        public int $count,
    ) {}
}
