<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\Documentation;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\Tests\Shop\MoveGoods;
use EugeneErg\Sync\Tests\Shop\NoteFilter;
use EugeneErg\Sync\Tests\Shop\NoteView;
use EugeneErg\Sync\Tests\Shop\Shop;
use EugeneErg\Sync\Tests\World\Desk;
use EugeneErg\Sync\Tests\World\World;
use EugeneErg\SyncSchema\Check;
use EugeneErg\SyncSchema\InvalidDocument;
use EugeneErg\SyncSchema\JsonSchema;
use EugeneErg\SyncSchema\ManyField;
use EugeneErg\SyncSchema\Reader;
use EugeneErg\SyncSchema\Writer;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use ReflectionException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class DocumentationTest extends TestCase
{
    /**
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testTellsWhatTheServerHas(): void
    {
        $document = Documentation::of(Compiler::compile([Shop::class]), limits: new Limits(maxPage: 7, commands: 8), retentionDays: 9);

        self::assertStringEqualsFile(__DIR__ . '/Shop/schema.json', Writer::write($document));
    }

    /** @throws ReflectionException */
    public function testUsualLimits(): void
    {
        $limits = Documentation::of(Compiler::compile([World::class, Desk::class]))->limits;

        self::assertSame([200, 100, 30], [$limits->page, $limits->commands, $limits->retentionDays]);
    }

    /** @throws ReflectionException */
    public function testRulesOfAKeyAreNotTold(): void
    {
        $describer = new Told([
            NoteFilter::class => JsonSchema::of(['type' => 'object', 'description' => 'Which ones', 'properties' => [
                'state' => ['type' => 'integer', 'minimum' => 1],
                'maker' => ['type' => ['integer', 'null'], 'minimum' => 1, 'title' => 'a', 'description' => 'b', 'deprecated' => true],
            ]]),
            MoveGoods::class => JsonSchema::of(['type' => 'object', 'properties' => [
                'goods' => ['type' => ['array', 'null'], 'items' => ['type' => 'integer', 'minimum' => 1], 'maxItems' => 5],
                'to' => true,
                'note' => ['pattern' => '^a'],
                'maker' => ['type' => 'string', 'format' => 'uuid'],
            ]]),
        ]);
        $document = Documentation::of(Compiler::compile([Shop::class]), $describer);
        $notes = ($document->types['good'] ?? null)?->fields['notes'] ?? null;
        self::assertInstanceOf(ManyField::class, $notes);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'description' => 'Which ones', 'properties' => [
            'state' => ['type' => 'integer', 'minimum' => 1, 'description' => 'what it is in'],
            'maker' => ['title' => 'a', 'description' => 'b', 'deprecated' => true, 'type' => ['string', 'null']],
        ]]), $notes->arguments->schema);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'properties' => [
            'goods' => ['type' => ['array', 'null'], 'items' => ['type' => 'string'], 'maxItems' => 5, 'description' => 'those that go'],
            'to' => ['type' => 'string'],
            'note' => ['type' => 'string'],
            'maker' => ['type' => 'string'],
        ]]), ($document->commands['moveGoods'] ?? null)?->arguments->schema);
    }

    /** @throws ReflectionException */
    public function testAKeyMayBeToldInSeveralWays(): void
    {
        $describer = new Told([
            NoteFilter::class => JsonSchema::of(['type' => 'object', 'properties' => [
                'maker' => ['title' => 'a', 'anyOf' => [['type' => 'null'], ['type' => 'integer', 'minItems' => 1], true]],
            ]]),
            MoveGoods::class => JsonSchema::of(['type' => 'object', 'properties' => [
                'goods' => ['title' => 'a', 'anyOf' => [['type' => 'array', 'minItems' => 1, 'uniqueItems' => true, 'contains' => true], ['type' => 'object', 'maxItems' => 7]]],
                'to' => false,
                'note' => ['anyOf' => [['type' => 'string']]],
                'maker' => ['type' => 'string'],
            ]]),
        ]);
        $document = Documentation::of(Compiler::compile([Shop::class]), $describer);
        $notes = ($document->types['good'] ?? null)?->fields['notes'] ?? null;
        self::assertInstanceOf(ManyField::class, $notes);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'properties' => ['maker' => ['title' => 'a', 'type' => ['string', 'null']]]]), $notes->arguments->schema);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'properties' => [
            'goods' => ['title' => 'a', 'type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'uniqueItems' => true, 'description' => 'those that go'],
            'to' => ['type' => 'string'],
            'note' => ['type' => 'string'],
            'maker' => ['type' => 'string'],
        ]]), ($document->commands['moveGoods'] ?? null)?->arguments->schema);
    }

    /** @throws ReflectionException */
    public function testTheHydratorKnowsBetterWhatToSay(): void
    {
        $describer = new Told([
            NoteFilter::class => JsonSchema::of(['type' => 'object', 'properties' => ['state' => true, 'maker' => ['type' => 'string'], 'another' => ['type' => 'string'], 'never' => false]]),
            MoveGoods::class => JsonSchema::of(['type' => 'object', 'properties' => [
                'goods' => ['type' => 'array', 'description' => 'Goods'],
                'to' => ['type' => 'string'],
                'note' => ['type' => 'string'],
                'maker' => ['type' => 'string'],
                'count' => true,
            ]]),
        ]);
        $document = Documentation::of(Compiler::compile([Shop::class]), $describer);
        $notes = ($document->types['good'] ?? null)?->fields['notes'] ?? null;
        self::assertInstanceOf(ManyField::class, $notes);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'properties' => ['state' => ['description' => 'what it is in'], 'maker' => ['type' => 'string'], 'another' => ['type' => 'string'], 'never' => false]]), $notes->arguments->schema);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'properties' => [
            'goods' => ['description' => 'Goods', 'type' => 'array', 'items' => ['type' => 'string']],
            'to' => ['type' => 'string'],
            'note' => ['type' => 'string'],
            'maker' => ['type' => 'string'],
            'count' => ['description' => 'how many of each'],
        ]]), ($document->commands['moveGoods'] ?? null)?->arguments->schema);
    }

    /** @throws ReflectionException */
    public function testWhatIsSaidChangesNoData(): void
    {
        self::assertStringNotContainsString('sold in the shop', serialize(Compiler::compile([Shop::class])));
    }

    /** @throws ReflectionException */
    public function testTellsWhatTheStandardHasNoWordsFor(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessage(<<<'TEXT'
            The front cannot be told of the server:
            /reads/note/args: It must describe an object: "type": "object" and "properties".
            /reads/note/key: It must be an argument that is the key of "note", and the read must give one record.
            TEXT);
        Documentation::of(Compiler::compile([KeyedByNothing::class]), new Told([Nothing::class => JsonSchema::of(['type' => 'object'])]));
    }

    /**
     * @throws InvalidDocument
     * @throws JsonException
     * @throws ReflectionException
     */
    public function testTheWorldIsTold(): void
    {
        $document = Documentation::of(Compiler::compile([World::class, Desk::class]));

        self::assertSame([], Check::problems($document));
        self::assertEquals($document->types['book'] ?? null, Reader::read(Writer::write($document))->types['book'] ?? null);
    }
}

final readonly class Nothing {}

final class KeyedByNothing
{
    /** @throws LogicException */
    #[Read('note', NoteView::class, key: 'state')]
    public function note(Nothing $filter): ?NoteView
    {
        throw new LogicException('It is never asked.');
    }
}
