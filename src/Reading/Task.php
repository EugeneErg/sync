<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Reading;

/**
 * Open a found record in a portion with a choice.
 *
 * @internal
 */
final readonly class Task
{
    public function __construct(public Portion $portion, public Record $record, public object $view, public Choice $choice) {}
}
