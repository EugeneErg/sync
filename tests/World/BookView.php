<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Field;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version;
use EugeneErg\Sync\Reading\Hidden;
use EugeneErg\Sync\Reading\Lazy;

#[Type('book')]
#[Many('reviews', ReviewView::class, paged: true)]
#[Many('editions', EditionView::class)]
final readonly class BookView
{
    public function __construct(
        #[Key]
        public int $id,
        public string $title,
        #[Version]
        public int $revision,
        #[One(AuthorView::class)]
        public ?int $author,
        public Money $price,
        public Hidden|string $cost,
        public Lazy|string $summary,
        #[Field('json')]
        public mixed $extra,
    ) {}
}
