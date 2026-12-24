<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;
use EugeneErg\Sync\Commands\Rejected;

/** The method does a command of the front. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Command
{
    /**
     * @param bool                  $anyVersion  the command suits whatever others did to the record meanwhile, like "add one";
     *                                           without it a record changed by somebody else means a conflict
     * @param bool                  $replaceable a later one with the same keys may take the place of one which was not sent yet,
     *                                           like "move the card"
     * @param array<string, string> $rejects     the reasons of {@see Rejected} by code, each with what it means
     */
    public function __construct(public string $name, public bool $anyVersion = false, public bool $replaceable = false, public array $rejects = []) {}
}
