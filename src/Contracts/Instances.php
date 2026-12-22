<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

/** The container of the project, or its factory. */
interface Instances
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function get(string $class): object;
}
