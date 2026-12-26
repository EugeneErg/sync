<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Bureau;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class ReadSecret
{
    public function __construct(#[KeyOf(SecretView::class)] public string $id) {}
}
