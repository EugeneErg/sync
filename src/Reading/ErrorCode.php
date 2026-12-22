<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

enum ErrorCode: string
{
    case UnknownRead = 'unknown_read';
    case UnknownField = 'unknown_field';
    case InvalidSelect = 'invalid_select';
    case InvalidArgs = 'invalid_args';
    case Denied = 'denied';
    case TooMany = 'too_many';
    case TooHeavy = 'too_heavy';
    case Internal = 'internal';
}
