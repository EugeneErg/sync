<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

/** Checks the arguments the front sent and builds their object. */
interface Hydrator
{
    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $data
     *
     * @return T
     *
     * @throws InvalidArguments
     */
    public function hydrate(string $class, array $data): object;
}
