<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Bureau;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Type;

#[Type('news'), Many('hints', SecretView::class)]
final readonly class NewsView
{
    public function __construct(#[Key] public string $id, #[One(SecretView::class)] public string $secret) {}
}
