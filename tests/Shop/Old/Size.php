<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop\Old;

final readonly class Size
{
    public function __construct(public string $name, public \EugeneErg\Sync\Tests\Shop\Size $real) {}
}
