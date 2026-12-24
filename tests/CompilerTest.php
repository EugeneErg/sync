<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use DateTimeImmutable;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\Field;
use EugeneErg\Sync\Attributes\Key;
use EugeneErg\Sync\Attributes\KeyOf;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Many;
use EugeneErg\Sync\Attributes\NewKey;
use EugeneErg\Sync\Attributes\One;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Attributes\Type;
use EugeneErg\Sync\Attributes\Version;
use EugeneErg\Sync\Reading\Context;
use EugeneErg\Sync\Reading\Hidden;
use EugeneErg\Sync\Reading\Lazy;
use EugeneErg\Sync\Reading\Page;
use EugeneErg\Sync\Reading\Selection;
use EugeneErg\Sync\Reading\Slice;
use EugeneErg\Sync\Schema\CommandMethod;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\FieldType;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\Schema\KeyArgument;
use EugeneErg\Sync\Schema\KeyRole;
use EugeneErg\Sync\Schema\Link;
use EugeneErg\Sync\Schema\Method;
use EugeneErg\Sync\Schema\Parameter;
use EugeneErg\Sync\Schema\ReadMethod;
use EugeneErg\Sync\Schema\RecordType;
use EugeneErg\Sync\Schema\Result;
use EugeneErg\Sync\Schema\Schema;
use EugeneErg\Sync\Schema\ValueKind;
use EugeneErg\Sync\Tests\World\AuthorView;
use EugeneErg\Sync\Tests\World\BookFilter;
use EugeneErg\Sync\Tests\World\BookKey;
use EugeneErg\Sync\Tests\World\BookOnly;
use EugeneErg\Sync\Tests\World\BookView;
use EugeneErg\Sync\Tests\World\CommentView;
use EugeneErg\Sync\Tests\World\CreateBook;
use EugeneErg\Sync\Tests\World\Desk;
use EugeneErg\Sync\Tests\World\EditionView;
use EugeneErg\Sync\Tests\World\Money;
use EugeneErg\Sync\Tests\World\ReviewView;
use EugeneErg\Sync\Tests\World\World;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use stdClass;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class CompilerTest extends TestCase
{
    /** @throws ReflectionException */
    public function testWorld(): void
    {
        $schema = Compiler::compile([World::class]);

        self::assertSame([AuthorView::class, BookView::class, CommentView::class, EditionView::class, ReviewView::class], array_keys($schema->types));
        self::assertSame(['book', 'books', 'authors', 'broken', 'comments', 'secrets'], array_values(array_intersect(['book', 'books', 'authors', 'broken', 'comments', 'secrets'], array_keys($schema->reads))));
        self::assertSame(['authors', 'book', 'books', 'broken', 'comments', 'secrets'], array_keys($schema->reads));

        $book = $schema->type(BookView::class);
        $text = new FieldType(ValueKind::Text);
        self::assertSame(['book', 'id', true, 'revision'], [$book->name, $book->key, $book->intKey, $book->version?->name]);
        self::assertEquals([
            'title' => $text,
            'revision' => new FieldType(ValueKind::Int),
            'price' => new FieldType(ValueKind::Object, fields: ['amount' => new FieldType(ValueKind::Decimal), 'currency' => $text], class: Money::class),
            'cost' => $text,
            'summary' => $text,
            'extra' => new FieldType(ValueKind::Json, true),
        ], $book->fields);
        self::assertEquals([
            'author' => new Link('author', AuthorView::class),
            'reviews' => new Link('reviews', ReviewView::class, true, true),
            'editions' => new Link('editions', EditionView::class, true),
        ], $book->links);
        self::assertSame(['cost'], $book->hidden);
        self::assertFalse($schema->type(EditionView::class)->intKey);
        self::assertNull($schema->type(EditionView::class)->version);

        self::assertEquals(new ReadMethod('books', BookView::class, new Method(World::class, 'books', [Parameter::Arguments, Parameter::Page, Parameter::Context, Parameter::Selection], BookFilter::class, Result::Slice)), $schema->reads['books'] ?? null);
        self::assertEquals(new ReadMethod('book', BookView::class, new Method(World::class, 'book', [Parameter::Arguments, Parameter::Context, Parameter::Selection], BookKey::class, Result::One), 'id'), $schema->reads['book'] ?? null);
        self::assertSame(Result::Records, ($schema->reads['authors'] ?? null)?->method->result);
        self::assertSame('booksById', $schema->lookup(BookView::class)->name);
        self::assertSame('replies', $schema->list(CommentView::class, 'replies')->name);
        self::assertSame($book, $schema->named('book'));
        self::assertNull($schema->named('nothing'));
    }

    /** @throws ReflectionException */
    public function testHashTellsWhatTheClientSees(): void
    {
        $hash = Compiler::compile([World::class])->hash;

        self::assertSame($hash, Compiler::compile([World::class])->hash);
        self::assertNotSame($hash, Compiler::compile([World::class, AllReads::class])->hash);
        self::assertNotSame(Compiler::compile([AllReads::class])->hash, Compiler::compile([OtherReads::class])->hash);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $hash);
        self::assertNotSame(Compiler::compile([OneReads::class])->hash, Compiler::compile([OneReads::class, AllLookup::class])->hash);
    }

    /** @throws ReflectionException */
    public function testTypesOfFields(): void
    {
        $fields = Compiler::compile([AllReads::class])->type(All::class)->fields;

        self::assertEquals([
            'int' => new FieldType(ValueKind::Int, true),
            'float' => new FieldType(ValueKind::Float),
            'bool' => new FieldType(ValueKind::Bool),
            'moment' => new FieldType(ValueKind::DateTime, true),
            'day' => new FieldType(ValueKind::Date),
            'kind' => new FieldType(ValueKind::Enum, values: ['paper']),
            'price' => new FieldType(ValueKind::Decimal, true),
            'names' => new FieldType(ValueKind::List, true, new FieldType(ValueKind::Text)),
            'prices' => new FieldType(ValueKind::List, false, new FieldType(ValueKind::Decimal)),
            'sums' => new FieldType(ValueKind::List, false, new FieldType(ValueKind::Object, fields: ['amount' => new FieldType(ValueKind::Decimal), 'currency' => new FieldType(ValueKind::Text)], class: Money::class)),
            'secret' => new FieldType(ValueKind::Int, true),
            'twoSums' => new FieldType(ValueKind::Object, fields: ['a' => new FieldType(ValueKind::Object, fields: $money = ['amount' => new FieldType(ValueKind::Decimal), 'currency' => new FieldType(ValueKind::Text)], class: Money::class), 'b' => new FieldType(ValueKind::Object, true, fields: $money, class: Money::class)], class: TwoSums::class),
        ], $fields);
    }

    /** @throws ReflectionException */
    public function testCommands(): void
    {
        $schema = Compiler::compile([World::class, Desk::class]);
        $create = new CommandMethod('createBook', Desk::class, 'createBook', [true, false], CreateBook::class, [
            new KeyArgument('id', BookView::class, KeyRole::Named),
            new KeyArgument('author', AuthorView::class, KeyRole::Mentioned, true),
        ], null, false);

        self::assertEquals($create, $schema->commands['createBook'] ?? null);
        self::assertEquals([new KeyArgument('id', EditionView::class, KeyRole::Created), new KeyArgument('book', BookView::class, KeyRole::Mentioned, true)], ($schema->commands['createEdition'] ?? null)?->keys);
        self::assertEquals(new CommandMethod('reviseBook', Desk::class, 'reviseBook', [true, false], BookOnly::class, [new KeyArgument('id', BookView::class, KeyRole::Changed, true)], null, true), $schema->commands['reviseBook'] ?? null);
        self::assertEquals(new CommandMethod('countBooks', Desk::class, 'countBooks', [false], null, [], new FieldType(ValueKind::Int), false), $schema->commands['countBooks'] ?? null);
        self::assertEquals([new KeyArgument('ids', BookView::class, KeyRole::Changed, true, true)], ($schema->commands['joinBooks'] ?? null)?->keys);
        self::assertSame(['breakBook', 'breakShop', 'closeShop'], \array_slice(array_keys($schema->commands), 0, 3));
        self::assertSame(Compiler::compile([World::class])->hash, $schema->hash, 'the commands do not make the clients read everything again');
        self::assertSame(['a_b', 'mention', 'stop'], array_keys(Compiler::compile([FineCommands::class])->commands));
    }

    /** @throws ReflectionException */
    public function testFieldWithoutATypeMayBeNull(): void
    {
        self::assertEquals(['value' => new FieldType(ValueKind::Decimal, true)], Compiler::compile([OldReads::class])->type(Old::class)->fields);
    }

    /**
     * @param list<class-string> $services
     *
     * @throws ReflectionException
     */
    #[DataProvider('provideBrokenSchemaTellsWhatToDoCases')]
    public function testBrokenSchemaTellsWhatToDo(string $message, array $services): void
    {
        try {
            Compiler::compile($services);
        } catch (InvalidSchema $exception) {
            self::assertSame($message, str_replace(__NAMESPACE__ . '\\', '', $exception->getMessage()));

            return;
        }

        self::fail('The schema was taken.');
    }

    /** @return iterable<string, array{string, list<class-string>}> */
    public static function provideBrokenSchemaTellsWhatToDoCases(): iterable
    {
        yield 'no type' => ['NoType must have #[Type] and exactly one field with #[Key].', [NoTypeReads::class]];

        yield 'two keys' => ['TwoKeys must have #[Type] and exactly one field with #[Key].', [TwoKeysReads::class]];

        yield 'two versions' => ['TwoVersions must have at most one field with #[Version].', [TwoVersionsReads::class]];

        yield 'float key' => ['FloatKey::$id: a key is an int or a string, make a compound key one string.', [FloatKeyReads::class]];

        yield 'null key' => ['NullKey::$id: a key is an int or a string, make a compound key one string.', [NullKeyReads::class]];

        yield 'type name' => ["BadName: the type 'a:b' must be named with letters, digits and _.", [BadNameReads::class]];

        yield 'type name twice' => ["Same and One_ have the same #[Type('one')].", [OneReads::class, SameReads::class]];

        yield 'list name' => ["BadList: the field '\$x' must be named with letters, digits and _.", [BadListReads::class]];

        yield 'list named as a field' => ["ListAsField: 'name' names both a list and another field.", [ListAsFieldReads::class]];

        yield 'list named as a link' => ["ListAsLink: 'other' names both a list and another field.", [ListAsLinkReads::class]];

        yield 'list named as the key' => ["ListAsKey: 'id' names both a list and another field.", [ListAsKeyReads::class]];

        yield 'nothing gives a list' => ["Lonely: nothing gives the list 'items', add a method with #[ListOf(Lonely::class, 'items')].", [LonelyReads::class]];

        yield 'nothing finds a record' => ['Linked::$one: nothing finds One_, add a method with #[Lookup(One_::class)].', [LinkedReads::class]];

        yield 'read name' => ["BadRead::get(): the read '\$record' must be named with letters, digits and _.", [BadRead::class]];

        yield 'read name with a dash' => ["DashRead::get(): the read 'a-b' must be named with letters, digits and _.", [DashRead::class]];

        yield 'read name with an end of line' => ["LineRead::get(): the read 'a\n' must be named with letters, digits and _.", [LineRead::class]];

        yield 'list name with a dash' => ["DashList: the field 'a-b' must be named with letters, digits and _.", [DashListReads::class]];

        yield 'list name with an end of line' => ["LineList: the field 'a\n' must be named with letters, digits and _.", [LineListReads::class]];

        yield 'type name with an end of line' => ["LineType: the type 'a\n' must be named with letters, digits and _.", [LineTypeReads::class]];

        yield 'field name' => ["Foreign: the field 'имя' must be named with letters, digits and _.", [ForeignReads::class]];

        yield 'command twice' => ["OneCommand::do(): the command 'one' is already done by OneCommand::do().", [OneCommand::class, OneCommand::class]];

        yield 'command name' => ["DashCommand::do(): the command 'a-b' must be named with letters, digits and _.", [DashCommand::class]];

        yield 'command name with an end of line' => ["LineCommand::do(): the command 'a\n' must be named with letters, digits and _.", [LineCommand::class]];

        yield 'command takes a text' => ['TextCommand::do(): $text is not known what to give, take one class of arguments and EugeneErg\Sync\Commands\Context.', [TextCommand::class]];

        yield 'command takes two' => ['TwoCommand::do(): $b is not known what to give, take one class of arguments and EugeneErg\Sync\Commands\Context.', [TwoCommand::class]];

        yield 'command returns one of two' => ['EitherCommand::do() must return nothing or one type.', [EitherCommand::class]];

        yield 'command returns nobody knows what' => ['UnknownCommand::do() must return nothing or one type.', [UnknownCommand::class]];

        yield 'command returns a record' => ['RecordCommand::do() holds the record One_: keep its key and mark it #[One(One_::class)].', [RecordCommand::class]];

        yield 'new key is a number' => ['NumberKey::$id: a #[NewKey] is a string and is not a #[KeyOf].', [NumberKeyCommand::class]];

        yield 'new key is an old one' => ['BothKeys::$id: a #[NewKey] is a string and is not a #[KeyOf].', [BothKeysCommand::class]];

        yield 'key inside another object' => ['KeyInside::$id: the keys of a command stand among its own arguments, not inside another object.', [InsideCommand::class]];

        yield 'new key inside another object' => ['NewKeyInside::$id: the keys of a command stand among its own arguments, not inside another object.', [NewInsideCommand::class]];

        yield 'nothing finds a version' => ['VersionedKey::$id: nothing finds Versioned to compare its #[Version], add a method with #[Lookup(Versioned::class)].', [VersionedCommand::class]];

        yield 'read twice' => ["OneReads::get(): the read 'one' is already given by OneReads::get().", [OneReads::class, OneReads::class]];

        yield 'lookup twice' => ['OneLookup::find(): One_ already has a #[Lookup], OneLookup::find().', [OneLookup::class, OneLookup::class]];

        yield 'lookup without keys' => ['NoKeysLookup::find() must take the array of keys.', [NoKeysLookup::class]];

        yield 'lookup with a page' => ['PageLookup::find(): a #[Lookup] takes the keys, may take Selection and Context, and returns an array or an iterable of records.', [PageLookup::class]];

        yield 'lookup with arguments' => ['ArgumentsLookup::find(): a #[Lookup] takes the keys, may take Selection and Context, and returns an array or an iterable of records.', [ArgumentsLookup::class]];

        yield 'lookup of one' => ['SingleLookup::find(): a #[Lookup] takes the keys, may take Selection and Context, and returns an array or an iterable of records.', [SingleLookup::class]];

        yield 'list of nothing' => ["StrangeList::list(): One_ has no #[Many('items', ...)].", [StrangeList::class]];

        yield 'list of one' => ["LinkAsList::list(): Linked has no #[Many('one', ...)].", [LinkAsList::class]];

        yield 'list twice' => ["LonelyList::list(): the list 'items' of Lonely already has a #[ListOf].", [LonelyList::class, LonelyList::class]];

        yield 'list with a page' => ['PagedLonely::list(): a list without pages takes the keys of the owners, does not take Page, and returns array<key, list<record>>.', [PagedLonely::class]];

        yield 'list without a page' => ['UnpagedPaged::list(): a list with pages takes the keys of the owners and Page, and returns array<key, Slice>.', [UnpagedPaged::class]];

        yield 'list which returns a slice' => ['SlicePaged::list(): a list with pages takes the keys of the owners and Page, and returns array<key, Slice>.', [SlicePaged::class]];

        yield 'unknown parameter' => ['UnknownParameter::get(): $name is not known what to give, take a class of arguments, Page, Selection or Context.', [UnknownParameter::class]];

        yield 'keys in a read' => ['KeysRead::get(): $keys is not known what to give, take a class of arguments, Page, Selection or Context.', [KeysRead::class]];

        yield 'parameter twice' => ['TwiceParameter::get(): $b repeats what another parameter takes.', [TwiceParameter::class]];

        yield 'slice without a page' => ['SliceNoPage::get() returns Slice, so it must take Page.', [SliceNoPage::class]];

        yield 'null instead of a slice' => ['NullSlice::get() must return a record, an array or an iterable of records, or take Page and return Slice.', [NullSlice::class]];

        yield 'one with a page' => ['OneWithPage::get() must return a record, an array or an iterable of records, or take Page and return Slice.', [OneWithPage::class]];

        yield 'returns nothing' => ['ReturnsNothing::get() must return a record, an array or an iterable of records, or take Page and return Slice.', [ReturnsNothing::class]];

        yield 'array field' => ['ArrayField::$values has the type array, which the protocol does not know: name it with #[Field].', [ArrayFieldReads::class]];

        yield 'two types' => ['TwoTypes::$value must have one type besides null, Hidden and Lazy.', [TwoTypesReads::class]];

        yield 'no type of a field' => ['Untyped::$value must have one type besides null, Hidden and Lazy.', [UntypedReads::class]];

        yield 'unknown field' => ["UnknownField::\$value: #[Field('money')] is unknown, take 'decimal', 'date' or 'json'.", [UnknownFieldReads::class]];

        yield 'record inside' => ['RecordInside::$one holds the record One_: keep its key and mark it #[One(One_::class)].', [RecordInsideReads::class]];

        yield 'value in itself' => ['Matryoshka holds itself: a value is sent whole, make it a record with #[Type] and #[Key].', [MatryoshkaReads::class]];

        yield 'key in a value' => ['KeyedValue::$id: only a record has keys and links, add #[Type] to KeyedValue.', [KeyedValueReads::class]];

        yield 'link in a value' => ['LinkedValue::$one: only a record has keys and links, add #[Type] to LinkedValue.', [LinkedValueReads::class]];

        yield 'empty value' => ['EmptyHolder::$value: EmptyValue has no public fields to send.', [EmptyHolderReads::class]];
    }

    /**
     * @param callable(Schema): mixed $ask
     *
     * @throws ReflectionException
     */
    #[DataProvider('provideUnknownIsNotGivenCases')]
    public function testUnknownIsNotGiven(string $message, callable $ask): void
    {
        $schema = Compiler::compile([OneReads::class]);
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessage($message);
        $ask($schema);
    }

    /** @return iterable<array{string, callable(Schema): mixed}> */
    public static function provideUnknownIsNotGivenCases(): iterable
    {
        yield [BookView::class . ' is not a record of the schema.', static fn(Schema $schema): RecordType => $schema->type(BookView::class)];

        yield [One_::class . ' has no #[Lookup].', static fn(Schema $schema): Method => $schema->lookup(One_::class)];

        yield [One_::class . " has no #[ListOf] for 'items'.", static fn(Schema $schema): Method => $schema->list(One_::class, 'items')];
    }
}

enum Kind: string
{
    case Paper = 'paper';
}

final readonly class TwoSums
{
    public function __construct(public Money $a, public ?Money $b) {}
}

#[Type('all')]
final readonly class All
{
    /**
     * @param null|list<string> $names
     * @param list<string>      $prices
     * @param list<Money>       $sums
     */
    public function __construct(
        #[Key]
        public string $id,
        public ?int $int,
        public float $float,
        public bool $bool,
        public ?DateTimeImmutable $moment,
        #[Field('date')]
        public DateTimeImmutable $day,
        public Kind $kind,
        #[Field('decimal')]
        public ?string $price,
        #[Field(list: 'string')]
        public ?array $names,
        #[Field(list: 'decimal')]
        public array $prices,
        #[Field(list: Money::class)]
        public array $sums,
        public Hidden|int|Lazy|null $secret,
        public TwoSums $twoSums,
        private string $own = 'not sent',
    ) {}

    public function own(): string
    {
        return $this->own;
    }
}

final class AllReads
{
    #[Read('all', All::class)]
    public function get(): ?All
    {
        throw new LogicException('Never called.');
    }
}

final class OtherReads
{
    #[Read('other', All::class)]
    public function get(): ?All
    {
        throw new LogicException('Never called.');
    }
}

#[Type('one')]
final readonly class One_
{
    public function __construct(#[Key] public int $id) {}
}
final class OneReads
{
    #[Read('one', One_::class)]
    public function get(): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final readonly class NoType
{
    public function __construct(#[Key] public int $id) {}
}

#[Type('twokeys')]
final readonly class TwoKeys
{
    public function __construct(#[Key] public int $id, #[Key] public int $other) {}
}

#[Type('twoversions')]
final readonly class TwoVersions
{
    public function __construct(#[Key] public int $id, #[Version] public int $a, #[Version] public int $b) {}
}

#[Type('floatkey')]
final readonly class FloatKey
{
    public function __construct(#[Key] public float $id) {}
}

#[Type('nullkey')]
final readonly class NullKey
{
    public function __construct(#[Key] public ?int $id) {}
}

#[Type('a:b')]
final readonly class BadName
{
    public function __construct(#[Key] public int $id) {}
}

#[Type('one')]
final readonly class Same
{
    public function __construct(#[Key] public int $id) {}
}

#[Type('badlist')]
#[Many('$x', One_::class)]
final readonly class BadList
{
    public function __construct(#[Key] public int $id) {}
}

#[Type('listasfield')]
#[Many('name', One_::class)]
final readonly class ListAsField
{
    public function __construct(#[Key] public int $id, public string $name) {}
}

#[Type('listaslink')]
#[Many('other', One_::class)]
final readonly class ListAsLink
{
    public function __construct(#[Key] public int $id, #[One(One_::class)] public int $other) {}
}

#[Type('listaskey')]
#[Many('id', One_::class)]
final readonly class ListAsKey
{
    public function __construct(#[Key] public int $id) {}
}

#[Type('lonely')]
#[Many('items', One_::class)]
final readonly class Lonely
{
    public function __construct(#[Key] public int $id) {}
}

#[Type('linked')]
final readonly class Linked
{
    public function __construct(#[Key] public int $id, #[One(One_::class)] public ?int $one) {}
}

#[Type('arrayfield')]

final readonly class ArrayField
{
    /** @param list<string> $values */
    public function __construct(#[Key] public int $id, public array $values) {}
}

#[Type('twotypes')]
final readonly class TwoTypes
{
    public function __construct(#[Key] public int $id, public int|string $value) {}
}

#[Type('unknownfield')]
final readonly class UnknownField
{
    public function __construct(#[Key] public int $id, #[Field('money')] public string $value) {}
}

#[Type('recordinside')]
final readonly class RecordInside
{
    public function __construct(#[Key] public int $id, public One_ $one) {}
}

#[Type('matryoshkaholder')]
final readonly class MatryoshkaHolder
{
    public function __construct(#[Key] public int $id, public Matryoshka $doll) {}
}

#[Type('keyedholder')]
final readonly class KeyedHolder
{
    public function __construct(#[Key] public int $id, public KeyedValue $value) {}
}

#[Type('linkedholder')]
final readonly class LinkedHolder
{
    public function __construct(#[Key] public int $id, public LinkedValue $value) {}
}

#[Type('emptyholder')]
final readonly class EmptyHolder
{
    public function __construct(#[Key] public int $id, public EmptyValue $value) {}
}

final readonly class Matryoshka
{
    public function __construct(public ?self $inner) {}
}

final readonly class KeyedValue
{
    public function __construct(#[Key] public int $id) {}
}

final readonly class LinkedValue
{
    public function __construct(#[One(One_::class)] public int $one) {}
}

final readonly class EmptyValue {}

#[Type('untyped')]
final class Untyped
{
    /** @var mixed */
    public $value;

    public function __construct(#[Key] public readonly int $id) {}
}

final class NoTypeReads
{
    #[Read('x', NoType::class)]
    public function get(): ?NoType
    {
        throw new LogicException('Never called.');
    }
}

final class TwoKeysReads
{
    #[Read('x', TwoKeys::class)]
    public function get(): ?TwoKeys
    {
        throw new LogicException('Never called.');
    }
}

final class TwoVersionsReads
{
    #[Read('x', TwoVersions::class)]
    public function get(): ?TwoVersions
    {
        throw new LogicException('Never called.');
    }
}

final class FloatKeyReads
{
    #[Read('x', FloatKey::class)]
    public function get(): ?FloatKey
    {
        throw new LogicException('Never called.');
    }
}

final class NullKeyReads
{
    #[Read('x', NullKey::class)]
    public function get(): ?NullKey
    {
        throw new LogicException('Never called.');
    }
}

final class BadNameReads
{
    #[Read('x', BadName::class)]
    public function get(): ?BadName
    {
        throw new LogicException('Never called.');
    }
}

final class BadListReads
{
    #[Read('x', BadList::class)]
    public function get(): ?BadList
    {
        throw new LogicException('Never called.');
    }
}

final class ListAsFieldReads
{
    #[Read('x', ListAsField::class)]
    public function get(): ?ListAsField
    {
        throw new LogicException('Never called.');
    }
}

final class ListAsLinkReads
{
    #[Read('x', ListAsLink::class)]
    public function get(): ?ListAsLink
    {
        throw new LogicException('Never called.');
    }
}

final class ListAsKeyReads
{
    #[Read('x', ListAsKey::class)]
    public function get(): ?ListAsKey
    {
        throw new LogicException('Never called.');
    }
}

final class LonelyReads
{
    #[Read('x', Lonely::class)]
    public function get(): ?Lonely
    {
        throw new LogicException('Never called.');
    }
}

final class LinkedReads
{
    #[Read('x', Linked::class)]
    public function get(): ?Linked
    {
        throw new LogicException('Never called.');
    }
}

final class ArrayFieldReads
{
    #[Read('x', ArrayField::class)]
    public function get(): ?ArrayField
    {
        throw new LogicException('Never called.');
    }
}

final class TwoTypesReads
{
    #[Read('x', TwoTypes::class)]
    public function get(): ?TwoTypes
    {
        throw new LogicException('Never called.');
    }
}

final class UnknownFieldReads
{
    #[Read('x', UnknownField::class)]
    public function get(): ?UnknownField
    {
        throw new LogicException('Never called.');
    }
}

final class RecordInsideReads
{
    #[Read('x', RecordInside::class)]
    public function get(): ?RecordInside
    {
        throw new LogicException('Never called.');
    }
}

final class EmptyHolderReads
{
    #[Read('x', EmptyHolder::class)]
    public function get(): ?EmptyHolder
    {
        throw new LogicException('Never called.');
    }
}

final class UntypedReads
{
    #[Read('x', Untyped::class)]
    public function get(): ?Untyped
    {
        throw new LogicException('Never called.');
    }
}

final class SameReads
{
    #[Read('same', Same::class)]
    public function get(): ?Same
    {
        throw new LogicException('Never called.');
    }
}

final class MatryoshkaReads
{
    #[Read('x', MatryoshkaHolder::class)]
    public function get(): ?MatryoshkaHolder
    {
        throw new LogicException('Never called.');
    }
}

final class KeyedValueReads
{
    #[Read('x', KeyedHolder::class)]
    public function get(): ?KeyedHolder
    {
        throw new LogicException('Never called.');
    }
}

final class LinkedValueReads
{
    #[Read('x', LinkedHolder::class)]
    public function get(): ?LinkedHolder
    {
        throw new LogicException('Never called.');
    }
}

final class BadRead
{
    #[Read('$record', One_::class)]
    public function get(): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class OneLookup
{
    /**
     * @param list<int> $keys
     *
     * @return list<One_>
     */
    #[Lookup(One_::class)]
    public function find(array $keys): array
    {
        return [];
    }
}

final class NoKeysLookup
{
    /**
     * @return list<One_>
     */
    #[Lookup(One_::class)]
    public function find(Context $context): array
    {
        return [];
    }
}

final class PageLookup
{
    /**
     * @param list<int> $keys
     *
     * @return list<One_>
     */
    #[Lookup(One_::class)]
    public function find(array $keys, Page $page): array
    {
        return [];
    }
}

final class ArgumentsLookup
{
    /**
     * @param list<int> $keys
     *
     * @return list<One_>
     */
    #[Lookup(One_::class)]
    public function find(array $keys, BookKey $key): array
    {
        return [];
    }
}

final class SingleLookup
{
    /**
     * @param list<int> $keys
     */
    #[Lookup(One_::class)]
    public function find(array $keys): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class StrangeList
{
    /**
     * @param list<int> $keys
     *
     * @return array<int, list<One_>>
     */
    #[ListOf(One_::class, 'items')]
    public function list(array $keys): array
    {
        return [];
    }
}

final class LinkAsList
{
    /**
     * @param list<int> $keys
     *
     * @return array<int, list<One_>>
     */
    #[ListOf(Linked::class, 'one')]
    public function list(array $keys): array
    {
        return [];
    }
}

final class LonelyList
{
    /**
     * @param list<int> $keys
     *
     * @return array<int, list<One_>>
     */
    #[ListOf(Lonely::class, 'items')]
    public function list(array $keys): array
    {
        return [];
    }
}

final class PagedLonely
{
    /**
     * @param list<int> $keys
     *
     * @return array<int, Slice>
     */
    #[ListOf(Lonely::class, 'items')]
    public function list(array $keys, Page $page): array
    {
        return [];
    }
}

final class UnpagedPaged
{
    /**
     * @param list<int> $keys
     *
     * @return array<int, Slice>
     */
    #[ListOf(BookView::class, 'reviews')]
    public function list(array $keys): array
    {
        return [];
    }
}

final class SlicePaged
{
    /**
     * @param list<int> $keys
     */
    #[ListOf(BookView::class, 'reviews')]
    public function list(array $keys, Page $page): Slice
    {
        return new Slice([]);
    }
}

final class UnknownParameter
{
    #[Read('x', One_::class)]
    public function get(string $name): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class KeysRead
{
    /**
     * @param list<int> $keys
     */
    #[Read('x', One_::class)]
    public function get(array $keys): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class TwiceParameter
{
    #[Read('x', One_::class)]
    public function get(Selection $a, Selection $b): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class SliceNoPage
{
    #[Read('x', One_::class)]
    public function get(): Slice
    {
        return new Slice([]);
    }
}

final class NullSlice
{
    #[Read('x', One_::class)]
    public function get(Page $page): ?Slice
    {
        throw new LogicException('Never called.');
    }
}

final class OneWithPage
{
    #[Read('x', One_::class)]
    public function get(Page $page): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class ReturnsNothing
{
    #[Read('x', One_::class)]
    public function get(): void {}
}

final class DashRead
{
    #[Read('a-b', One_::class)]
    public function get(): ?One_
    {
        throw new LogicException('Never called.');
    }
}

final class LineRead
{
    #[Read("a\n", One_::class)]
    public function get(): ?One_
    {
        throw new LogicException('Never called.');
    }
}

#[Type('dash')]
#[Many('a-b', One_::class)]
final readonly class DashList
{
    public function __construct(#[Key] public int $id) {}
}

final class DashListReads
{
    #[Read('x', DashList::class)]
    public function get(): ?DashList
    {
        throw new LogicException('Never called.');
    }
}

#[Type('line')]
#[Many("a\n", One_::class)]
final readonly class LineList
{
    public function __construct(#[Key] public int $id) {}
}

final class LineListReads
{
    #[Read('x', LineList::class)]
    public function get(): ?LineList
    {
        throw new LogicException('Never called.');
    }
}

#[Type("a\n")]
final readonly class LineType
{
    public function __construct(#[Key] public int $id) {}
}

final class LineTypeReads
{
    #[Read('x', LineType::class)]
    public function get(): ?LineType
    {
        throw new LogicException('Never called.');
    }
}

#[Type('foreign')]
final readonly class Foreign
{
    public function __construct(#[Key] public int $id, public string $имя) {}
}

final class ForeignReads
{
    #[Read('x', Foreign::class)]
    public function get(): ?Foreign
    {
        throw new LogicException('Never called.');
    }
}

final class AllLookup
{
    /**
     * @param list<string> $keys
     *
     * @return list<All>
     */
    #[Lookup(All::class)]
    public function find(array $keys): array
    {
        throw new LogicException('Never called.');
    }
}

#[Type('old')]
final class Old
{
    /** @var null|string */
    #[Field('decimal')]
    public $value;

    public function __construct(#[Key] public readonly int $id) {}
}

final class OldReads
{
    #[Read('old', Old::class)]
    public function get(): ?Old
    {
        throw new LogicException('Never called.');
    }
}

final class OneCommand
{
    #[Command('one')]
    public function do(): void
    {
        throw new LogicException('Never called.');
    }
}

final class DashCommand
{
    #[Command('a-b')]
    public function do(): void
    {
        throw new LogicException('Never called.');
    }
}

final class LineCommand
{
    #[Command("a\n")]
    public function do(): void
    {
        throw new LogicException('Never called.');
    }
}

final class TextCommand
{
    #[Command('one')]
    public function do(string $text): void
    {
        throw new LogicException('Never called.');
    }
}

final class TwoCommand
{
    #[Command('one')]
    public function do(Plain $a, Plain $b): void
    {
        throw new LogicException('Never called.');
    }
}

final class EitherCommand
{
    #[Command('one')]
    public function do(): int|string
    {
        throw new LogicException('Never called.');
    }
}

final class UnknownCommand
{
    /** @return mixed */
    #[Command('one')]
    public function do()
    {
        throw new LogicException('Never called.');
    }
}

final class RecordCommand
{
    #[Command('one')]
    public function do(): One_
    {
        throw new LogicException('Never called.');
    }
}

final readonly class Plain
{
    public function __construct(public int $a) {}
}

final readonly class NumberKey
{
    public function __construct(#[NewKey(One_::class)] public int $id) {}
}

final class NumberKeyCommand
{
    #[Command('one')]
    public function do(NumberKey $a): void
    {
        throw new LogicException('Never called.');
    }
}

final readonly class BothKeys
{
    public function __construct(#[NewKey(One_::class)] #[KeyOf(One_::class)] public string $id) {}
}

final class BothKeysCommand
{
    #[Command('one')]
    public function do(BothKeys $a): void
    {
        throw new LogicException('Never called.');
    }
}

final readonly class KeyInside
{
    public function __construct(#[KeyOf(One_::class)] public int $id) {}
}

final readonly class Around
{
    public function __construct(public KeyInside $inside) {}
}

final class InsideCommand
{
    #[Command('one')]
    public function do(Around $a): void
    {
        throw new LogicException('Never called.');
    }
}

final readonly class NewKeyInside
{
    public function __construct(#[NewKey(One_::class)] public string $id) {}
}

final readonly class NewAround
{
    public function __construct(public Deeper $deeper) {}
}

final readonly class Deeper
{
    public function __construct(public NewKeyInside $inside) {}
}

final class NewInsideCommand
{
    #[Command('one')]
    public function do(NewAround $a): void
    {
        throw new LogicException('Never called.');
    }
}

#[Type('versioned')]
final readonly class Versioned
{
    public function __construct(#[Key] public int $id, #[Version] public int $revision) {}
}

final readonly class VersionedKey
{
    public function __construct(#[KeyOf(Versioned::class)] public int $id) {}
}

final class VersionedCommand
{
    #[Command('one')]
    public function do(VersionedKey $a): void
    {
        throw new LogicException('Never called.');
    }
}

final readonly class VersionedMention
{
    public function __construct(#[KeyOf(Versioned::class, reference: true)] public int $id, #[KeyOf(One_::class)] public ?int $one, public ?self $same = null) {}
}

final class FineCommands
{
    #[Command('stop')]
    public function stop(stdClass $nothing): never
    {
        throw new LogicException('Never called.');
    }

    #[Command('mention')]
    public function mention(VersionedMention $command): void
    {
        throw new LogicException('Never called.');
    }

    #[Command('a_b')]
    public function nothing(): void
    {
        throw new LogicException('Never called.');
    }
}
