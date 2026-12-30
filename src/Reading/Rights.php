<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Instances;
use EugeneErg\Sync\Schema\Access;

/**
 * Asks the project whether the user may call a method.
 *
 * @internal
 */
final readonly class Rights
{
    public function __construct(private Instances $instances) {}

    /**
     * @param string $method to tell the log of
     *
     * @throws Denied
     */
    public function check(Access $access, ?Account $account, string $method): void
    {
        if ($access->isForGuests) {
            return;
        }

        if ($account === null) {
            throw new Denied("{$method}() is not for guests; if it is, say #[ForGuests].");
        }

        if ($access->right !== null && !$this->instances->get($access->right)->has($account)) {
            throw new Denied("{$method}() needs {$access->right}, and {$account->id} has it not.");
        }
    }
}
