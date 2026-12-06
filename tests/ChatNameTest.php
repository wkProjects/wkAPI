<?php

declare(strict_types=1);

namespace wkprojects\wkapi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use wkprojects\wkapi\ChatName;

final class ChatNameTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> name and its canonical form, null if it isn't a name */
    public static function names(): iterable
    {
        yield 'lower case' => ['kaffee', 'kaffee'];
        yield 'capitals' => ['Kaffee_Klatsch-1', 'kaffee_klatsch-1'];
        yield 'shortest' => ['abc', 'abc'];
        yield 'longest' => [str_repeat('a', 20), str_repeat('a', 20)];
        yield 'digits' => ['123', '123'];
        yield 'dash and underscore inside' => ['a-_b', 'a-_b'];
        yield 'too short' => ['ab', null];
        yield 'too long' => [str_repeat('a', 21), null];
        yield 'empty' => ['', null];
        yield 'starts with a dash' => ['-kaffee', null];
        yield 'starts with an underscore' => ['_kaffee', null];
        yield 'ends with a dash' => ['kaffee-', null];
        yield 'ends with an underscore' => ['kaffee_', null];
        yield 'dot' => ['kaffee.klatsch', null];
        yield 'space' => ['kaffee klatsch', null];
        yield 'slash' => ['kaffee/x', null];
        yield 'umlaut' => ['käffchen', null];
        yield 'whitespace around' => [' kaffee ', null];
        yield 'trailing newline' => ["kaffee\n", null];
    }

    #[DataProvider('names')]
    public function testNormalize(string $name, ?string $canonical): void
    {
        self::assertSame($canonical, ChatName::normalize($name));
        self::assertSame($canonical !== null, ChatName::isValid($name));
    }

    #[DataProvider('names')]
    public function testCanonicalPatternAcceptsOnlyCanonicalNames(string $name, ?string $canonical): void
    {
        self::assertSame($canonical === $name, preg_match('/' . ChatName::CANONICAL_PATTERN . '/D', $name) === 1);
    }

    public function testPatternFindsTheChatInAnAddress(): void
    {
        $address = 'https://server1.webkicks.de/Kaffee/chat_st/Nick/';
        preg_match('%^https://server1\.webkicks\.de/(' . ChatName::PATTERN . ')/chat_st/%', $address, $m);

        self::assertSame('Kaffee', $m[1] ?? null);
    }
}
