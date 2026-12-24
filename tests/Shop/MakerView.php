<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\Type;

#[Type('maker')]
final readonly class MakerView
{
    public function __construct(#[Key] public string $code) {}
}
