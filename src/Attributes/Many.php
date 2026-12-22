<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The record owns a list of other records; a method with #[ListOf] gives it. */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class Many
{
    /** @param class-string $class */
    public function __construct(public string $name, public string $class, public bool $paged = false) {}
}
