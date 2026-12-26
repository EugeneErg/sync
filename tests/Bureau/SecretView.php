<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Bureau;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version;

#[Type('secret')]
final readonly class SecretView
{
    public function __construct(#[Key] public string $id, #[Version] public int $version) {}
}
