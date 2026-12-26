<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use EugeneErg\Sync\Account;

/**
 * What only some of the users may do at all: moderate, see the reports. Whether a record is his is another question, for
 * the query which takes it.
 */
interface Right
{
    /** It is asked at every request, so a right taken away does not work at once. */
    public function has(Account $account): bool;
}
