<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

enum State: string
{
    case Fresh = 'new';
    case Used = 'used';
}
