<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The type of a field PHP does not tell: 'decimal', 'date', 'json', or the elements of a list. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class Field
{
    /** @param null|class-string|string $list the type of the elements, or their class */
    public function __construct(public ?string $type = null, public ?string $list = null) {}
}
