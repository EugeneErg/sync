# eugene-erg/sync

The front chooses the data it needs, gets only what has changed since the last time, and a record met by ten paths is sent once. The classes of your project describe what may be seen; the package gathers the links in batches and never sends a field you have not described.

> **This is the first part: the server side of reading.** The commands, which survive offline, the storages for PDO and the client for the browser are designed in the [specification](docs/specification.md) (in Russian) and are not written yet. The protocol may change until 1.0.

The package knows no framework and no storage: requests are PSR-7, the entry is a PSR-15 handler, and where your data comes from is your business.

## What the front may see

```php
use EugeneErg\Sync\Attributes\{Key, ListOf, Lookup, Many, One, Read, Type, Version};
use EugeneErg\Sync\Reading\{Context, Page, Slice};

#[Type('book')]
#[Many('reviews', ReviewView::class, paged: true)]
final readonly class BookView
{
    public function __construct(
        #[Key] public int $id,
        #[Version] public int $revision,
        public string $title,
        #[One(AuthorView::class)] public ?int $author,   // the key of the author
    ) {}
}

#[Type('author')]
final readonly class AuthorView
{
    public function __construct(#[Key] public int $id, public string $name) {}
}

#[Type('review')]
final readonly class ReviewView
{
    public function __construct(#[Key] public int $id, public string $text) {}
}
```

A field the user may not see is `Hidden::Value`; a field which costs a lot is `Lazy::of(fn () => ...)`, counted only when it is asked for.

## Where it comes from

```php
final readonly class BookFilter
{
    public function __construct(public ?string $genre = null) {}
}

final class Library
{
    public function __construct(private Books $books) {}

    #[Read('books', BookView::class)]
    public function books(BookFilter $filter, Page $page, Context $context): Slice
    {
        $context->follow('books');                       // read again when this topic changes

        return Slice::of($this->books->take($filter, $page->after, $page->until, $page->size + 1), $page, fn (BookView $book) => (string) $book->id);
    }

    #[Lookup(AuthorView::class)]                          // one call for all the books of the answer
    public function authors(array $ids): iterable
    {
        return $this->books->authors($ids);
    }

    #[ListOf(BookView::class, 'reviews')]                 // one call too: a slice for every book
    public function reviews(array $books, Page $page): array
    {
        return array_map(fn (array $reviews) => Slice::of($reviews, $page, fn (ReviewView $review) => (string) $review->id), $this->books->reviews($books, $page));
    }
}
```

## The entry

```php
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Sync;

$sync = new Sync(
    Compiler::compile([Library::class]),   // the attributes are checked here: a mistake names the class, the reason and the cure
    accounts: $accounts,                   // who asks; your class implements Contracts\Accounts
    instances: $instances,                 // your container behind Contracts\Instances
    responses: $psr17,
    streams: $psr17,
    secret: $secret,                       // at least 16 bytes, hides the names of the topics
    marks: $marks,                         // Contracts\Marks; without it every answer is whole
);

$response = $sync->handle($request);       // POST /sync/read with the header Sync-Protocol: 1
```

`transactions` gives all the reads of a request one snapshot of the data, and keeps the failure of one method from spoiling the others.

## What goes over the network

```json
{ "reads": { "shelf": { "name": "books", "page": { "size": 2 }, "select": {
    "title": true,
    "author": { "select": { "name": true } }
} } } }
```

```json
{ "outcomes": null, "reads": { "shelf": {
    "kind": "full", "mark": "kZ0…",
    "root": [{ "$": 0 }, { "$": 1 }],
    "refs": [
        { "t": "book", "k": "1", "v": { "revision": 1, "title": "Dune", "author": { "$": 2 } } },
        { "t": "book", "k": "2", "v": { "revision": 1, "title": "Dune Messiah", "author": { "$": 2 } } },
        { "t": "author", "k": "7", "v": { "name": "Herbert" } }
    ],
    "topics": ["…"], "end": "2", "more": true
} } }
```

Every record is sent once and is pointed at by its number. The next time the client sends the `mark`, and gets `same`, or `delta` with the changed records and the keys of the `gone` ones. A portion fails on its own: the others are answered.

## The tests of the protocol

[`protocol/`](protocol) holds the stories which every server and every client passes, in any language: a request, the answer to it, and how many times the project was called.

```bash
composer check   # code style, static analysis, tests, mutation testing
```
