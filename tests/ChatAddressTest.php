<?php

declare(strict_types=1);

namespace wkprojects\wkapi\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use wkprojects\wkapi\ChatAddress;

final class ChatAddressTest extends TestCase
{
    /** @return iterable<string, array{string, ?int, string}> input, server, name */
    public static function chats(): iterable
    {
        yield 'name' => ['kaffee', null, 'kaffee'];
        yield 'name with capitals' => ['Kaffee', null, 'kaffee'];
        yield 'whitespace around' => ["  kaffee \n", null, 'kaffee'];
        yield 'trailing slash' => ['kaffee/', null, 'kaffee'];
        yield 'leading slash' => ['/kaffee', null, 'kaffee'];
        yield 'slashes around' => ['//kaffee/', null, 'kaffee'];
        yield 'name with path' => ['kaffee/chat_st', null, 'kaffee'];
        yield 'shortest' => ['abc', null, 'abc'];
        yield 'longest' => [str_repeat('a', 20), null, str_repeat('a', 20)];
        yield 'address' => ['https://server2.webkicks.de/kaffee/', 2, 'kaffee'];
        yield 'address without trailing slash' => ['https://server2.webkicks.de/kaffee', 2, 'kaffee'];
        yield 'address with path' => ['http://server1.webkicks.de/kaffee_klatsch-1/chat_st/', 1, 'kaffee_klatsch-1'];
        yield 'address with capitals' => ['HTTPS://Server1.Webkicks.de/Kaffee_Klatsch-1/', 1, 'kaffee_klatsch-1'];
        yield 'address without scheme' => ['server3.webkicks.de/quiz', 3, 'quiz'];
        yield 'address without server' => ['webkicks.de/quiz', null, 'quiz'];
    }

    #[DataProvider('chats')]
    public function testParse(string $input, ?int $server, string $name): void
    {
        $address = ChatAddress::parse($input);

        self::assertNotNull($address);
        self::assertSame($server, $address->server);
        self::assertSame($name, $address->name);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidInputs(): iterable
    {
        yield 'empty' => [''];
        yield 'only a slash' => ['/'];
        yield 'too short' => ['ab'];
        yield 'too short before a slash' => ['a/b'];
        yield 'too long' => [str_repeat('a', 21)];
        yield 'starts with a dash' => ['-kaffee'];
        yield 'ends with an underscore' => ['kaffee_'];
        yield 'other characters' => ['kaffee klatsch'];
        yield 'address without chat' => ['https://server1.webkicks.de/'];
        yield 'address with an invalid name' => ['https://server1.webkicks.de/ab/'];
        yield 'other site' => ['https://example.org/kaffee'];
        yield 'other site ending in webkicks.de' => ['https://server1.evilwebkicks.de/kaffee'];
    }

    #[DataProvider('invalidInputs')]
    public function testParseRejectsInputWithoutAChatName(string $input): void
    {
        self::assertNull(ChatAddress::parse($input));
    }
}
