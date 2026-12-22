<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/** What a method of reading returns. */
enum Result
{
    case One;
    case Records;
    case Slice;
}
