# eugene-erg/sync

The front chooses the data it needs, gets only what has changed since the last time, and a record met by ten paths is sent once. A command it sends twice is done once. The classes of your project describe what may be seen; the package gathers the links in batches and never sends a field you have not described.

> **This is the server side: reading and commands.** The client is [sync-js](https://github.com/EugeneErg/sync-js). The commands done by a worker are designed in the [specification](docs/specification.md) (in Russian) and are not written yet.

The package knows no framework and no storage: requests are PSR-7, the entry is a PSR-15 handler, and where your data comes from is your business.

```bash
composer require eugene-erg/sync
```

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

## What the front may do

```php
use EugeneErg\Sync\Attributes\{Command, NewKey, KeyOf};
use EugeneErg\Sync\Commands\Context as Commanded;
use EugeneErg\Sync\Commands\Rejected;

final readonly class CreateReview
{
    public function __construct(
        #[NewKey(ReviewView::class)] public string $id,                  // the client has already given it a temporary id
        #[KeyOf(BookView::class, reference: true)] public int $book,     // only mentioned: the command does not change it
        public string $text,
    ) {}
}

final readonly class RenameBook
{
    public function __construct(#[KeyOf(BookView::class)] public int $id, public string $title) {}
}

final class Desk
{
    public function __construct(private Books $books) {}

    #[Command('createReview')]
    public function createReview(CreateReview $command, Commanded $context): void
    {
        $context->created($command->id, $this->books->review($command));   // the real id
        $context->changed("book:{$command->book}");                        // who follows the topic reads again
    }

    #[Command('renameBook')]
    public function renameBook(RenameBook $command, Commanded $context): void
    {
        if ($command->title === '') {
            throw new Rejected('no_title', 'A book must have a title.');
        }

        $this->books->rename($command);
        $context->changed("book:{$command->id}");
    }
}
```

- **Done once.** The client sends a command again when it has got no answer; the server finds it in the journal and answers the same.
- **Nobody overwrites others.** When the record has a `#[Version]` and somebody else has changed it since the user saw it, the command is rejected with `conflict` and is not called at all. A command which suits any version, like "add one", says so: `#[Command('like', anyVersion: true)]`.
- **Temporary ids.** Create a record and go on working with it before the server has answered: the next commands get the real id.
- **A refusal and a failure are different.** `Rejected` is for good, and the client takes the effect back. Any other exception leaves no trace, and the client sends the command again; the commands linked with it wait.

### Files

```php
final readonly class AddPhoto
{
    /** @param string $photo the picture itself */
    public function __construct(#[KeyOf(AdView::class)] public int $ad, #[File] public string $photo) {}
}
```

The front makes a name for the file and gives the command with it at once, even without a connection. The file goes by itself, by [tus](https://tus.io/protocols/resumable-upload), and the command after it. The handler gets not that name, but what your project knows the file by: the contract `Files` finds one by the other. Until all of the file is here, the command waits.

How files are brought and kept is not for this package: take [uploads](https://github.com/EugeneErg/uploads), or anything else.

## Who may

A method that gives data is closed to a guest until it says otherwise, and a command is never for him. So what you forget to mark is refused, and is not seen by everybody.

```php
#[Read('books', BookView::class), ForGuests]           // open to all
#[Read('orders', OrderView::class)]                    // to who has signed in
#[Read('reports', ReportView::class), Needs(Moderator::class)]
#[Command('hideReview'), Needs(Moderator::class)]      // to who has the right
```

```php
final readonly class Moderator implements Right        // Contracts\Right, made by your container
{
    public function __construct(private Staff $staff) {}

    public function has(Account $account): bool
    {
        return $this->staff->isModerator($account->id);
    }
}
```

- **Every method answers for itself**: `#[Read]`, `#[Lookup]` and `#[ListOf]`. The front may ask for a record by its key and without any list, so a `#[Lookup]` is a door too. When a list is open to a guest and shows the authors, the `#[Lookup]` of the authors must be open.
- **Who asks** is `$context->signedIn()` where a guest does not come, and `$context->account` where he does: null then.
- **The right is asked for at every request**, before the arguments are looked at. Taken away, it does not work at once.
- **A refusal is `denied`**, and the log says which method and which right. With `debug` the front is told it too.
- **Whether a record is his is not a right.** Take his records only, `WHERE owner = :id`: one query, and nothing changes between the question and the answer.

`$schema->rights()` gives all of them, to check at the start that the container makes each.

## What it asks of your project

The package does not know where your data lives. It asks for promises:

| Contract | Promises | Without it |
| --- | --- | --- |
| `Contracts\Accounts` | who asks | required |
| `Contracts\Instances` | gives the objects of your classes | required |
| `Contracts\UnitOfWork` | reads as at one moment; does all or nothing | no commands, and the reads of a request may differ in time |
| `Contracts\Journal` | remembers the finished commands, in the same work with your data | no commands |
| `Contracts\Marks` | remembers what the client has already got; may forget | every answer is whole |
| `Contracts\SignalSender` | tells the clients that a topic has changed | they read again by time |
| `Contracts\Files` | finds a file the client has brought | no commands with files |

### Signals

A command says what has changed by `$context->changed()`, and everything else by `Signals`: a job, cron, an address of its own.

```php
$signals = new Signals(new Topics($secret), $logger, $browsers, $anotherServer);   // as many channels as there are

$signals->changed("book:{$id}");                                                   // after the transaction
```

Who says it does not know who listens and by what. A channel is a `SignalSender`: Centrifugo, Mercure, a request to another server of yours. One that has failed is told to the log, and the others go on. Give the same object to `Sync`, as `signals:`, and the commands are told by all of them too.

A signal carries no data, and says only "read again". It is not for messages to people: those must not be lost.

In your tests `Testing\Heard` listens instead of a channel:

```php
$heard = new Heard(new Topics($secret));
(new Import($books, $heard->signals()))->run();

self::assertSame(1, $heard->times("book:{$id}"));
```

A journal is easy to write almost right. `Testing\JournalPromises` holds the tests of these promises for PHPUnit: use the trait in a test of your own.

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

What goes over the network in full, for those who write a client or a server of their own: [the sync standard](https://eugeneerg.github.io/docs/standards/sync/).

## The schema for the front

```php
use EugeneErg\Sync\Schema\{Compiler, Documentation};
use EugeneErg\SyncSchema\{Compatibility, Reader, Writer};

$document = Documentation::of(Compiler::compile([Books::class, Desk::class]));

file_put_contents('sync.schema.json', Writer::write($document));

// what would break a front made for the released version
$breaks = Compatibility::breaks(Reader::read($released), $document);
```

It is the file described by [the standard](https://eugeneerg.github.io/docs/standards/sync/schema), made from your classes. The arguments are told by a `Describer`: `SimpleHydrator` knows their types, and a hydrator with rules of its own tells the rules too. The keys of records become strings by themselves.

The `description` of a type, a field, a read, a command or an argument is the first paragraph of its phpdoc: over the class, the property or the method, or beside the name in `@param`. For a list it is that of the method with `#[ListOf]`. So what is only for your team goes in the next paragraph. It changes no hash and no data.

A command tells of itself more in its attribute: `#[Command('moveCard', replaceable: true, rejects: ['no_room' => 'The column is full.'])]`. A method with `#[Deprecated]` is marked in the schema.

## In your tests

`Testing\Front` asks your application as the client in a browser does, and gives back plain arrays:

```php
use EugeneErg\Sync\Testing\Front;

$front = new Front($site, new Psr17Factory(), ['Authorization' => "Bearer {$token}"]);   // $site is a handler of PSR-15

$id = Front::newId();
$front->run('createBook', ['id' => $id, 'title' => 'Dune', 'author' => '7']);
$front->run('renameBook', ['id' => $id, 'title' => 'Dune Messiah']);

self::assertSame(
    [['title' => 'Dune Messiah', 'author' => ['name' => 'Herbert']]],
    $front->list('books', ['title', 'author' => ['name']]),
);
self::assertSame('no_title', $front->refusal('renameBook', ['id' => $id, 'title' => ''])->reason);
```

- **The answer holds what was selected, and nothing else.** The key of a record is `'$key'`. A field hidden from this user is not there.
- **`one()`** is for a read of one record, and gives `null` when there is none.
- **A refusal does not pass unseen**: `run()` throws `Rejected`, `list()` and `one()` throw `ReadError`, and a request refused as a whole is a `Problem`. A command that has failed is another exception; the reason is in the log of your application.
- **Two users are two fronts.** Each remembers the versions it has read, so a `conflict` happens as it does in life. For that do not select the field of the version: it comes by itself.

## What is promised

Only a major version changes this:

- **The protocol**, as [the standard](https://eugeneerg.github.io/docs/standards/sync/) has it, and with it the texts that go to the client.
- **The classes without `@internal`**: their methods and the names of the parameters. PHPStan tells when you take another one, if you switch `featureToggles: internalTag: true` on. An attribute, `Limits` and `Sync` may get new parameters at the end, all with defaults: give them by their names.
- **What is in `Contracts`** is for you to implement, so it gets no new methods in a minor version. `JournalPromises` may get new tests of what is promised already.
- **What is kept**: a later version understands the journal and the marks that an earlier one has written.

The messages of the exceptions and of the log are for people and may change.

## The tests of the protocol

[`protocol/`](protocol) holds the stories which every server and every client passes, in any language: a request or commands, the answer, and how many times the project was called.

```bash
composer check   # code style, static analysis, tests, mutation testing
```
