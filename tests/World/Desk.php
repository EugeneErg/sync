<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use DomainException;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Commands\Context;
use EugeneErg\Sync\Commands\Rejected;
use EugeneErg\Sync\Contracts\Violation;
use EugeneErg\Sync\Reading\Denied;

/** The commands of the world of protocol/README.md. */
final class Desk
{
    /** @var array<string, int> */
    public array $calls = [];

    /** @var list<string> */
    public array $afterwards = [];

    public function __construct(private readonly Data $data) {}

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('createBook')]
    public function createBook(CreateBook $command, Context $context): void
    {
        $this->called('createBook');
        $id = $this->data->next('book');
        $this->data->put('book', $id, [
            'title' => $command->title, 'revision' => 1, 'genre' => 'sf', 'author' => $command->author, 'cost' => '0.00', 'summary' => '',
            'price' => ['amount' => '1.00', 'currency' => 'EUR'], 'extra' => null,
        ]);
        $this->checkTitle($command->title);
        $context->created($command->id, $id);
        $context->changed('books');
        $context->afterwards(fn() => $this->afterwards[] = "created {$id}");
    }

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('renameBook')]
    public function renameBook(RenameBook $command, Context $context): void
    {
        $this->called('renameBook');
        $this->revise($command->id, ['title' => $command->title], $context);
        $context->afterwards(fn() => $this->afterwards[] = "renamed {$command->id}");
        $this->checkTitle($command->title);
    }

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('reviseBook', anyVersion: true)]
    public function reviseBook(BookOnly $command, Context $context): void
    {
        $this->called('reviseBook');
        $this->revise($command->id, [], $context);
    }

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('joinBooks')]
    public function joinBooks(JoinBooks $command, Context $context): void
    {
        $this->called('joinBooks');

        foreach ($command->ids as $id) {
            $this->revise($id, ['genre' => 'joined'], $context);
        }
    }

    /** @throws DomainException */
    #[Command('dropBook')]
    public function dropBook(BookOnly $command, Context $context): void
    {
        $this->called('dropBook');
        $this->data->drop('book', $command->id);
        $context->changed("book:{$command->id}");
    }

    #[Command('createReview')]
    public function createReview(CreateReview $command, Context $context): void
    {
        $this->called('createReview');
        $id = $this->data->next('review');
        $this->data->put('review', $id, ['book' => $command->book, 'text' => $command->text, 'rating' => 5]);
        $context->created($command->id, $id);
        $context->changed("book:{$command->book}");
    }

    #[Command('createEdition')]
    public function createEdition(CreateEdition $command, Context $context): void
    {
        $this->called('createEdition');
        $this->data->put('edition', $command->id, ['book' => $command->book, 'year' => $command->year]);
        $context->changed("book:{$command->book}");
    }

    #[Command('countBooks')]
    public function countBooks(Context $context): int
    {
        $this->called('countBooks');
        $context->nothingChanged();

        return \count($this->data->all('book'));
    }

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('splitBook')]
    public function splitBook(SplitBook $command, Context $context): void
    {
        $this->called('splitBook');
        $this->revise($command->id, [], $context);

        foreach ([$command->first, $command->second] as $tempId) {
            $id = $this->data->next('book');
            $this->data->put('book', $id, [
                'title' => 'A half', 'revision' => 1, 'genre' => 'sf', 'author' => null, 'cost' => '0.00', 'summary' => '',
                'price' => ['amount' => '1.00', 'currency' => 'EUR'], 'extra' => null,
            ]);
            $context->created($tempId, $id);
        }

        $context->changed('books');
    }

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('moveReview')]
    public function moveReview(MoveReview $command, Context $context): void
    {
        $this->called('moveReview');
        $this->data->put('review', $command->id, ['book' => $command->to]);
        $this->revise($command->to, [], $context);
    }

    /**
     * @throws DomainException
     * @throws Rejected
     */
    #[Command('continueBook')]
    public function continueBook(ContinueBook $command, Context $context): void
    {
        $this->called('continueBook');
        $this->revise($command->id, ['summary' => "after {$command->after}"], $context);
    }

    /** @throws DomainException */
    #[Command('breakShop')]
    public function breakShop(): never
    {
        $this->called('breakShop');

        throw new DomainException('the shop is on fire');
    }

    #[Command('forget')]
    public function forget(): void
    {
        $this->called('forget');
    }

    #[Command('forgetId')]
    public function forgetId(CreateBook $command, Context $context): void
    {
        $this->called('forgetId');
        $context->changed('books');
    }

    /** @throws Denied */
    #[Command('closeShop')]
    public function closeShop(Context $context): void
    {
        $this->called('closeShop');
        $context->changed('books');

        if ($context->user() !== 'admin') {
            throw new Denied('not an admin');
        }
    }

    /** @throws DomainException */
    #[Command('breakBook')]
    public function breakBook(BookOnly $command, Context $context): void
    {
        $this->called('breakBook');
        $this->data->drop('book', $command->id);
        $context->afterwards(fn() => $this->afterwards[] = 'broken');

        throw new DomainException('the disk is full');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @throws DomainException
     * @throws Rejected
     */
    private function revise(int $id, array $values, Context $context): void
    {
        $book = $this->data->find('book', $id) ?? throw new Rejected('no_book', 'There is no such book.');
        $this->data->put('book', $id, [...$values, 'revision' => $book->int('revision') + 1]);
        $context->changed("book:{$id}");
    }

    /** @throws Rejected */
    private function checkTitle(string $title): void
    {
        if ($title === 'taken') {
            throw new Rejected('title_taken', 'There is such a title already.', [new Violation('/title', 'unique', 'It is taken.')]);
        }
    }

    private function called(string $name): void
    {
        $this->calls[$name] = ($this->calls[$name] ?? 0) + 1;
    }
}
