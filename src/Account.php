<?php

declare(strict_types=1);

namespace EugeneErg\Sync;

/** Who asks: the id keeps marks and commands of different users apart. */
final readonly class Account
{
    public function __construct(public string $id, public mixed $user = null) {}
}
