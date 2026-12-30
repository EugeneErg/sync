<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

/** @internal */
enum ValueKind: string
{
    case Text = 'string';
    case Int = 'int';
    case Float = 'float';
    case Decimal = 'decimal';
    case Bool = 'bool';
    case Date = 'date';
    case DateTime = 'datetime';
    case Json = 'json';
    case Enum = 'enum';
    case List = 'list';
    case Object = 'object';
}
