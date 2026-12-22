<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The method finds the records of the class by their keys; one the user may not see is left out. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Lookup
{
    /** @param class-string $class */
    public function __construct(public string $class) {}
}
