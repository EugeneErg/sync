# The tests of the protocol

The protocol itself is [the sync standard](https://eugeneerg.github.io/docs/standards/sync/).

One set for every implementation, in any language. An implementation of the server passes them by giving the world below and answering the requests; an implementation of the client, by applying the answers.

A file in `tests/` is one story:

```json
{
  "about": "what must hold",
  "user": "anna",
  "steps": [
    {
      "change": { "put": { "author": { "7": { "name": "Frank Herbert" } } }, "drop": { "book": ["2"] } },
      "forget": true,
      "request": {},
      "response": {},
      "calls": { "books": 1, "lookup author": 1 }
    }
  ]
}
```

- Every story begins with the data of `world.json`. `change` happens before the request: `put` changes the named fields of a record or adds a record, `drop` removes records.
- A step with `commands` instead of `request` sends them to `/commands`. The outcomes a server gives in the stories without commands are `null`: it has no journal there.
- `forget` loses everything kept under the marks. `user` of a step is who asks from now on.
- A mark is random, so the stories name them: `"mark": "@m1"` in a response means a mark not met before, and from then on `@m1` is that mark.
- `topics` hold the names of the topics; the server sends their HMAC-SHA256 with the secret `protocol-tests-secret`, the first 16 bytes in base64url, sorted by bytes.
- `calls`, when there, is how many times each method of the project was called.

## For a client only

A client stays on a device for years, and the server is changed meanwhile. The files of `client/` hold answers that no server of today gives, and `about` tells what the client must do with them. A server has nothing to pass there.

- `commands` or `reads` are what the client has asked for: before it, it was given the data of the usual kind.
- `response` is the answer to that.

## The world

| Record | Fields |
| --- | --- |
| `book`, key int | `title` string; `revision` int, the version; `price` value `{ amount: decimal, currency: string }`; `cost` string, only `admin` may see it; `summary` string, counted on demand; `extra` json; `author` one `author`, may be null; `reviews` many `review`, paged, args `{ rating?: int }`; `editions` many `edition`, not paged |
| `author`, key int | `name` string; `best` one `book`, may be null |
| `review`, key int | `text` string, `rating` int |
| `edition`, key string | `year` int |
| `comment`, key int | `text` string; `parent` one `comment`, may be null; `replies` many `comment`, paged |

| Read | Gives |
| --- | --- |
| `books`, args `{ genre?: string }` | a page of books by id; follows the topic `books` |
| `book`, args `{ id }` | one book or null; follows `book:{id}` |
| `authors` | a list without pages; follows `authors` |
| `comments` | a page of the comments without a parent, by id; follows `comments` |
| `secrets` | nobody but `admin` may read it; a page of books |
| `broken` | a method that fails |

- The cursor of a record is its id written with `c` before it: `c2`.
- An author marked `hidden` is seen only by `admin`; so the lookup of authors gives none.
- The lookup of an author follows `author:{id}` for every id it was asked for.

| Command | Does |
| --- | --- |
| `createBook`, args `{ id: new book, title, author?: mentions an author }` | adds a book with the revision 1; its real id is the largest one and 1 more; follows `books`. A title `taken` is refused with `title_taken` |
| `renameBook`, args `{ id: book, title }` | changes the title and adds 1 to the revision; `book:{id}`. A title `taken` is refused, an unknown book is refused with `no_book` |
| `reviseBook`, args `{ id: book }`, suits any version | adds 1 to the revision; `book:{id}` |
| `joinBooks`, args `{ ids: books }` | adds 1 to the revision of every one; `book:{id}` of every one |
| `continueBook`, args `{ id: book, after: mentions a book }` | adds 1 to the revision; `book:{id}` |
| `splitBook`, args `{ id: book, first: new book, second: new book }` | adds 1 to the revision and adds two books; `book:{id}` and `books` |
| `createReview`, args `{ id: new review, book: mentions a book, text }` | adds a review; `book:{book}` |
| `moveReview`, args `{ id: review, to: book }` | moves the review and adds 1 to the revision of the book; `book:{to}` |
| `createEdition`, args `{ id: new edition, the client makes the key itself, book: mentions a book, year }` | adds an edition; `book:{book}` |
| `countBooks` | returns the number of the books, changes nothing |
| `closeShop` | nobody but `admin` may do it |
| `breakBook`, args `{ id: book }`, and `breakShop` | always fail |

The versions of books are compared by one call of `lookup book` before a command and noticed by one after it.
