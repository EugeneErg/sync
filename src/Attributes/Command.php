<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The method does a command of the front. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Command
{
    /**
     * @param bool $anyVersion the command suits whatever others did to the record meanwhile, like "add one";
     *                         without it a record changed by somebody else means a conflict
     */
    public function __construct(public string $name, public bool $anyVersion = false) {}
}
