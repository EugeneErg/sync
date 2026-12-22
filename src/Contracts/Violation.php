<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

/** What is wrong with one argument; the pointer is a JSON Pointer. */
final readonly class Violation
{
    public function __construct(public string $pointer, public string $code, public string $detail) {}
}
