<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Testing\JournalPromises;
use EugeneErg\Sync\Tests\World\Data;
use EugeneErg\Sync\Tests\World\Office;
use EugeneErg\Sync\Tests\World\Row;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The journal the other tests stand on keeps the promises itself.
 *
 * @internal
 */
#[CoversNothing]
final class OfficeTest extends TestCase
{
    use JournalPromises;

    private Data $data;
    private Office $office;

    #[Override]
    protected function setUp(): void
    {
        $this->data = new Data([]);
        $this->office = new Office($this->data);
    }

    #[Override]
    protected function work(): UnitOfWork
    {
        return $this->office;
    }

    #[Override]
    protected function journal(): Journal
    {
        return $this->office;
    }

    #[Override]
    protected function write(string $text): void
    {
        $this->data->put('text', $this->data->next('text'), ['text' => $text]);
    }

    #[Override]
    protected function written(): array
    {
        return array_map(static fn(Row $row): string => $row->text('text'), $this->data->all('text'));
    }
}
