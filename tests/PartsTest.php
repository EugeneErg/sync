<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests;

use EugeneErg\Sync\Canonical;
use EugeneErg\Sync\Topics;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Sync')]
final class PartsTest extends TestCase
{
    /** @throws JsonException */
    public function testCanonical(): void
    {
        $value = (object) ['б' => 1, 'b' => (object) ['z' => [(object) ['y' => 1, 'x' => '/é']], 'a' => null], '10' => 1.5, '9' => ['k2' => 2, 'k1' => 1]];

        self::assertSame('{"10":1.5,"9":{"k1":1,"k2":2},"b":{"a":null,"z":[{"x":"/é","y":1}]},"б":1}', Canonical::json($value));
        self::assertSame("\"\u{2028}\"", Canonical::json("\u{2028}"));
        self::assertSame('{"10":1,"9":1}', Canonical::json(['9' => 1, '10' => 1]));
        self::assertSame(hash('xxh128', '5'), Canonical::hash(5));
    }

    public function testTopics(): void
    {
        $topics = new Topics('0123456789abcdef');
        $hash = $topics->hash('book:1');

        self::assertSame(rtrim(strtr(base64_encode(substr(hash_hmac('sha256', 'book:1', '0123456789abcdef', true), 0, 16)), '+/', '-_'), '='), $hash);
        self::assertMatchesRegularExpression('/^[\w-]{22}$/', $hash);

        $names = array_map(static fn(int $id): string => "book:{$id}", range(1, 20));
        $hashes = $topics->hashes($names);
        $sorted = $hashes;
        sort($sorted, SORT_STRING);
        self::assertSame($sorted, $hashes);
        self::assertSame($hashes, $topics->hashes(array_reverse($names)));
        self::assertMatchesRegularExpression('/^[\w-]{440}$/', implode('', $hashes));

        $this->expectException(InvalidArgumentException::class);
        new Topics('0123456789abcde');
    }
}
