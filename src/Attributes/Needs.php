<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;
use EugeneErg\Sync\Contracts\Right;

/** The method is only for the users who have the right; to the others it is not called. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Needs
{
    /** @param class-string<Right> $right */
    public function __construct(public string $right) {}
}
