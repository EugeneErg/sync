<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The argument is the key of a record; the protocol sends it as a string. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class KeyOf
{
    /** @param class-string $class */
    public function __construct(public string $class, public bool $reference = false) {}
}
