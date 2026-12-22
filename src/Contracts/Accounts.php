<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Contracts;

use EugeneErg\Sync\Account;
use Psr\Http\Message\ServerRequestInterface;

interface Accounts
{
    /**
     * @return null|Account null for a guest
     *
     * @throws Unauthenticated when the request must not be answered to a guest
     */
    public function current(ServerRequestInterface $request): ?Account;
}
