<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use EugeneErg\Sync\Contracts\SignalSender;
use Override;
use LogicException;

/** Remembers the signals. */
final class Bell implements SignalSender
{
    /** @var list<list<string>> */
    public array $rung = [];
    public bool $broken = false;

    #[Override]
    public function send(array $topics): void
    {
        $this->rung[] = $this->broken ? throw new LogicException('no connection') : $topics;
    }
}
