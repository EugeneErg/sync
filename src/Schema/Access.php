<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Schema;

use EugeneErg\Sync\Contracts\Right;

/**
 * Who may call a method.
 *
 * @internal
 */
final readonly class Access
{
    /** @param null|class-string<Right> $right null when it is enough to have signed in */
    public function __construct(public bool $isForGuests = false, public ?string $right = null) {}
}
