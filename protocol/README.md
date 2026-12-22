# The tests of the protocol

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
- `forget` loses everything kept under the marks. `user` of a step is who asks from now on.
- A mark is random, so the stories name them: `"mark": "@m1"` in a response means a mark not met before, and from then on `@m1` is that mark.
- `topics` hold the names of the topics; the server sends their HMAC-SHA256 with the secret `protocol-tests-secret`, the first 16 bytes in base64url, sorted by bytes.
- `calls`, when there, is how many times each method of the project was called.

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
