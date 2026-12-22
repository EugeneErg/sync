<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Contracts\Instances;
use LogicException;
use Override;

/** A container of what it was given. */
final readonly class Services implements Instances
{
    /** @param list<object> $services */
    public function __construct(private array $services) {}

    #[Override]
    public function get(string $class): object
    {
        foreach ($this->services as $service) {
            if ($service instanceof $class) {
                return $service;
            }
        }

        throw new LogicException("There is no {$class}.");
    }
}
