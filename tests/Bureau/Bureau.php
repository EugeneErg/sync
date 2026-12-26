<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\Bureau;

use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\ForGuests;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Needs;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Commands\Context;

/** Its news are for all, the papers for those who have signed in, and the secrets for the chief. */
final class Bureau
{
    /** @var list<string> */
    public array $called = [];

    /** @return list<NewsView> */
    #[Read('news', NewsView::class), ForGuests]
    public function news(): array
    {
        $this->called[] = 'news';

        return [new NewsView('1', '7')];
    }

    /** @return list<NewsView> */
    #[Read('papers', NewsView::class)]
    public function papers(): array
    {
        $this->called[] = 'papers';

        return [new NewsView('2', '7')];
    }

    /**
     * @param list<string> $keys
     *
     * @return list<SecretView>
     */
    #[Lookup(SecretView::class), Needs(Chief::class)]
    public function secrets(array $keys): array
    {
        $this->called[] = 'secrets';

        return array_map(static fn(string $key): SecretView => new SecretView($key, 1), $keys);
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, list<SecretView>>
     */
    #[ListOf(NewsView::class, 'hints')]
    public function hints(array $keys): array
    {
        $this->called[] = 'hints';

        return array_fill_keys($keys, []);
    }

    #[Command('burn'), Needs(Chief::class)]
    public function burn(Context $context): void
    {
        $this->called[] = 'burn';
        $context->nothingChanged();
    }

    #[Command('readSecret')]
    public function read(ReadSecret $secret, Context $context): void
    {
        $this->called[] = 'read';
        $context->nothingChanged();
    }
}
