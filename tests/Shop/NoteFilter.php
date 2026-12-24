<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class NoteFilter
{
    /** @param null|State $state what it is in */
    public function __construct(public ?State $state = null, #[KeyOf(MakerView::class)] public ?string $maker = null) {}
}
