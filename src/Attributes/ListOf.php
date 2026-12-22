<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The method gives the lists of many owners at once, by the key of the owner. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class ListOf
{
    /** @param class-string $class the class of the owner */
    public function __construct(public string $class, public string $name) {}
}
