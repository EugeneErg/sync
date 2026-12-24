<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Shop;

use Deprecated;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Reading\Page;
use EugeneErg\Sync\Reading\Slice;
use LogicException;

/** Is only described, and never asked. */
final class Shop
{
    /**
     * One good.
     *
     * @throws LogicException
     */
    #[Read('good', GoodView::class)]
    public function good(): ?GoodView
    {
        throw new LogicException('It is never asked.');
    }

    /** @return list<GoodView> */
    #[Deprecated]
    #[Read('goods', GoodView::class)]
    public function goods(): array
    {
        return [];
    }

    /**
     * @param list<int> $keys
     *
     * @return list<GoodView>
     */
    #[Lookup(GoodView::class)]
    public function goodsByKeys(array $keys): array
    {
        return [];
    }

    /**
     * @param list<string> $keys
     *
     * @return list<MakerView>
     */
    #[Lookup(MakerView::class)]
    public function makersByKeys(array $keys): array
    {
        return [];
    }

    /**
     * What was said of the good.
     *
     * @param list<int> $keys
     *
     * @return array<int, Slice>
     */
    #[Deprecated]
    #[ListOf(GoodView::class, 'notes')]
    public function notes(array $keys, NoteFilter $filter, Page $page): array
    {
        return [];
    }

    /**
     * @param list<int> $keys
     *
     * @return array<int, list<GoodView>>
     */
    #[ListOf(GoodView::class, 'parts')]
    public function parts(array $keys): array
    {
        return [];
    }

    /** Puts the goods in another place. */
    #[Command('moveGoods', replaceable: true, rejects: ['no_room' => 'There is no room.'])]
    public function moveGoods(MoveGoods $command): Size
    {
        return new Size([$command->count], null);
    }

    #[Deprecated]
    #[Command('clear', anyVersion: true)]
    public function clear(): void {}
}
