<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Bureau;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Right;
use Override;

final class Chief implements Right
{
    public string $name = 'anna';

    #[Override]
    public function has(Account $account): bool
    {
        return $account->id === $this->name;
    }
}
