<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Attributes\Field;

final readonly class Money
{
    public function __construct(#[Field('decimal')] public string $amount, public string $currency) {}
}
