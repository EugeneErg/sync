<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The field holds the key of a record; the front gets the record itself. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class One
{
    /** @param class-string $class */
    public function __construct(public string $class) {}
}
