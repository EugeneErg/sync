<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Attributes;

use Attribute;

/** The argument is the key of the record the command creates. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class NewKey
{
    /**
     * @param class-string $class      the class of the record
     * @param bool         $fromClient the client makes the real key itself, such as a UUID; otherwise it gives a temporary
     *                                 one, and the handler tells the real one to Context::created()
     */
    public function __construct(public string $class, public bool $fromClient = false) {}
}
