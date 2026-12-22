<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The class is a record: it has a name in the protocol and a key. */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Type
{
    public function __construct(public string $name) {}
}
