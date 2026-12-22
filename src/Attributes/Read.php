<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The front may begin a query with this method. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Read
{
    /**
     * @param class-string $class
     * @param null|string  $key   the argument which is the key of the record
     */
    public function __construct(public string $name, public string $class, public ?string $key = null) {}
}
