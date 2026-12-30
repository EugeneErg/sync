<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/**
 * What a parameter of a method takes.
 *
 * @internal
 */
enum Parameter
{
    case Keys;
    case Arguments;
    case Page;
    case Selection;
    case Context;
}
