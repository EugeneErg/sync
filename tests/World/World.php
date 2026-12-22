<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use DomainException;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Reading\Context;
use EugeneErg\Sync\Reading\Denied;
use EugeneErg\Sync\Reading\Hidden;
use EugeneErg\Sync\Reading\Lazy;
use EugeneErg\Sync\Reading\Page;
use EugeneErg\Sync\Reading\Selection;
use EugeneErg\Sync\Reading\Slice;

/** The world of protocol/README.md. */
final class World
{
    /** @var array<string, int> */
    public array $calls = [];

    public function __construct(public readonly Data $data) {}

    /** @throws DomainException */
    #[Read('books', BookView::class)]
    public function books(BookFilter $filter, Page $page, Context $context, Selection $fields): Slice
    {
        $this->called('books');
        $context->follow('books');
        $books = array_filter($this->data->all('book'), static fn(Row $book): bool => $filter->genre === null || $book->text('genre') === $filter->genre);

        return self::slice($this->views($books, $context, $fields), $page);
    }

    /** @throws DomainException */
    #[Read('book', BookView::class, key: 'id')]
    public function book(BookKey $key, Context $context, Selection $fields): ?BookView
    {
        $this->called('book');
        $context->follow("book:{$key->id}");
        $book = $this->data->find('book', $key->id);

        return $book === null ? null : $this->views([$book], $context, $fields)[0] ?? null;
    }

    /**
     * @return list<AuthorView>
     *
     * @throws DomainException
     */
    #[Read('authors', AuthorView::class)]
    public function authors(Context $context): array
    {
        $this->called('authors');
        $context->follow('authors');

        return $this->authorViews($this->data->all('author'), $context);
    }

    /** @throws DomainException */
    #[Read('comments', CommentView::class)]
    public function comments(Page $page, Context $context): Slice
    {
        $this->called('comments');
        $context->follow('comments');

        return self::slice(self::commentViews($this->data->children('comment', 'parent', null)), $page);
    }

    /**
     * @throws Denied
     * @throws DomainException
     */
    #[Read('secrets', BookView::class)]
    public function secrets(Page $page, Context $context, Selection $fields): Slice
    {
        return $context->user() === 'admin' ? self::slice($this->views($this->data->all('book'), $context, $fields), $page) : throw new Denied('not an admin');
    }

    /** @throws DomainException */
    #[Read('broken', BookView::class)]
    public function broken(): ?BookView
    {
        throw new DomainException('the table is on fire');
    }

    /**
     * @param array<int> $ids
     *
     * @return iterable<BookView>
     *
     * @throws DomainException
     */
    #[Lookup(BookView::class)]
    public function booksById(array $ids, Context $context, Selection $fields): iterable
    {
        $this->called('lookup book');

        foreach ($this->views($this->data->some('book', $ids), $context, $fields) as $book) {
            yield 'book' => $book;
        }
    }

    /**
     * @param array<int> $ids
     *
     * @return list<AuthorView>
     *
     * @throws DomainException
     */
    #[Lookup(AuthorView::class)]
    public function authorsById(array $ids, Context $context): array
    {
        $this->called('lookup author');

        foreach ($ids as $id) {
            $context->follow("author:{$id}");
        }

        return array_reverse($this->authorViews($this->data->some('author', $ids), $context));
    }

    /**
     * @param array<int> $ids
     *
     * @return list<CommentView>
     *
     * @throws DomainException
     */
    #[Lookup(CommentView::class)]
    public function commentsById(array $ids): array
    {
        $this->called('lookup comment');

        return self::commentViews($this->data->some('comment', $ids));
    }

    /**
     * @param array<int> $books
     *
     * @return array<int, Slice>
     *
     * @throws DomainException
     */
    #[ListOf(BookView::class, 'reviews')]
    public function reviews(array $books, ReviewFilter $filter, Page $page): array
    {
        $this->called('reviews');
        $slices = [];

        foreach ($books as $book) {
            $reviews = array_filter($this->data->children('review', 'book', $book), static fn(Row $row): bool => $filter->rating === null || $row->int('rating') === $filter->rating);

            if ($reviews !== []) {
                $slices[$book] = self::slice(array_values(array_map(static fn(Row $row): ReviewView => new ReviewView($row->id(), $row->text('text'), $row->int('rating')), $reviews)), $page);
            }
        }

        return $slices;
    }

    /**
     * @param array<int> $books
     *
     * @return array<int, list<EditionView>>
     *
     * @throws DomainException
     */
    #[ListOf(BookView::class, 'editions')]
    public function editions(array $books): array
    {
        $this->called('editions');
        $lists = [];

        foreach ($books as $book) {
            $lists[$book] = array_map(static fn(Row $row): EditionView => new EditionView((string) $row->key, $row->int('year')), $this->data->children('edition', 'book', $book));
        }

        return $lists;
    }

    /**
     * @param array<int> $comments
     *
     * @return array<int, Slice>
     *
     * @throws DomainException
     */
    #[ListOf(CommentView::class, 'replies')]
    public function replies(array $comments, Page $page): array
    {
        $this->called('replies');
        $slices = [];

        foreach ($comments as $comment) {
            $slices[$comment] = self::slice(self::commentViews($this->data->children('comment', 'parent', $comment)), $page);
        }

        return $slices;
    }

    private function called(string $name): void
    {
        $this->calls[$name] = ($this->calls[$name] ?? 0) + 1;
    }

    /** @param list<AuthorView|BookView|CommentView|ReviewView> $views */
    private static function slice(array $views, Page $page): Slice
    {
        $number = static fn(?string $cursor, int $default): int => $cursor === null ? $default : (int) substr($cursor, 1);
        $views = array_filter($views, static fn(object $view): bool => $view->id > $number($page->after, 0) && $view->id <= $number($page->until, PHP_INT_MAX));

        return Slice::of(array_values($views), $page, static fn(object $view): string => "c{$view->id}");
    }

    /**
     * @param array<Row> $rows
     *
     * @return list<BookView>
     *
     * @throws DomainException
     */
    private function views(array $rows, Context $context, Selection $fields): array
    {
        return array_values(array_map(static fn(Row $row): BookView => new BookView(
            $row->id(),
            $row->text('title'),
            $fields->has('revision') ? $row->int('revision') : throw new DomainException('the version is always asked for'),
            $row->key('author'),
            new Money($row->text('price.amount'), $row->text('price.currency')),
            $context->user() === 'admin' ? $row->text('cost') : Hidden::Value,
            $fields->has('summary') ? Lazy::of(static fn(): string => $row->text('summary')) : Lazy::skipped(),
            $row->raw('extra'),
        ), $rows));
    }

    /**
     * @param array<Row> $rows
     *
     * @return list<AuthorView>
     *
     * @throws DomainException
     */
    private function authorViews(array $rows, Context $context): array
    {
        $seen = array_filter($rows, static fn(Row $row): bool => $context->user() === 'admin' || $row->raw('hidden') !== true);

        return array_values(array_map(static fn(Row $row): AuthorView => new AuthorView($row->id(), $row->text('name'), $row->key('best')), $seen));
    }

    /**
     * @param array<Row> $rows
     *
     * @return list<CommentView>
     *
     * @throws DomainException
     */
    private static function commentViews(array $rows): array
    {
        return array_values(array_map(static fn(Row $row): CommentView => new CommentView($row->id(), $row->text('text'), $row->key('parent')), $rows));
    }
}
