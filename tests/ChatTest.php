<?php

declare(strict_types=1);

namespace wkprojects\wkapi\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use wkprojects\wkapi\Chat;
use wkprojects\wkapi\ChatState;
use wkprojects\wkapi\Constants;
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\ChatNotFoundException;

final class ChatTest extends TestCase
{
    private MockHandler $mock;

    /** @var \ArrayObject<int, array<mixed>> filled by Guzzle's history middleware */
    private \ArrayObject $history;

    private function client(): Client
    {
        $this->mock = new MockHandler();
        $history = new \ArrayObject();
        $this->history = $history;
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($history));
        return new Client(['handler' => $stack]);
    }

    /**
     * Creates a chat; the HEAD request of the constructor is answered with 200.
     *
     * @param Response|\Throwable ...$responses responses for the following requests
     */
    private function chat(?string $sid = null, Response|\Throwable ...$responses): Chat
    {
        $client = $this->client();
        $this->mock->append(new Response(200), ...$responses);
        return new Chat('server5', 'testchat', 'Bot', 'secret', $sid, $client);
    }

    private static function json(mixed $data): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function request(int $index): RequestInterface
    {
        $request = $this->history[$index]['request'] ?? null;
        self::assertInstanceOf(RequestInterface::class, $request);
        return $request;
    }

    /** @return array<string, string> */
    private function formData(int $index): array
    {
        parse_str((string) $this->request($index)->getBody(), $data);
        /** @var array<string, string> $data */
        return $data;
    }

    public function testConstructorChecksThatTheChatExists(): void
    {
        $this->chat();

        self::assertSame('HEAD', $this->request(0)->getMethod());
        self::assertSame('https://server5.webkicks.de/testchat', (string) $this->request(0)->getUri());
    }

    public function testConstructorThrowsForUnknownChat(): void
    {
        $client = $this->client();
        $this->mock->append(new Response(404));

        $this->expectException(ChatNotFoundException::class);
        new Chat('server5', 'nochat', null, null, null, $client);
    }

    public function testConstructorFollowsTheRedirectOfKnownChats(): void
    {
        // as on Webkicks: /<chat> redirects to /<chat>/
        $client = $this->client();
        $this->mock->append(
            new Response(301, ['Location' => 'https://server5.webkicks.de/testchat/']),
            new Response(200)
        );

        $chat = new Chat('server5', 'testchat', null, null, null, $client);

        self::assertSame('testchat', $chat->getCid());
        self::assertSame('https://server5.webkicks.de/testchat/', (string) $this->request(1)->getUri());
    }

    public function testConstructorThrowsWhenRedirectedAwayFromTheChat(): void
    {
        // as on Webkicks for /<chat>/ of an unknown chat
        $client = $this->client();
        $this->mock->append(new Response(301, ['Location' => 'https://www.webkicks.de/']), new Response(200));

        $this->expectException(ChatNotFoundException::class);
        new Chat('server5', 'nochat', null, null, null, $client);
    }

    public function testConstructorThrowsApiExceptionForOtherClientErrors(): void
    {
        $client = $this->client();
        $this->mock->append(new Response(429));

        $this->expectException(ApiException::class);
        new Chat('server5', 'testchat', null, null, null, $client);
    }

    public function testConstructorThrowsApiExceptionWhenWebkicksIsUnreachable(): void
    {
        $client = $this->client();
        $this->mock->append(new ConnectException('timeout', new Request('HEAD', '/')));

        $this->expectException(ApiException::class);
        new Chat('server5', 'testchat', null, null, null, $client);
    }

    public function testExceptionsStayCatchableAsException(): void
    {
        $client = $this->client();
        $this->mock->append(new Response(404));

        try {
            new Chat('server5', 'nochat', null, null, null, $client);
            self::fail('no exception thrown');
        } catch (\Exception $e) {
            self::assertInstanceOf(ChatNotFoundException::class, $e);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidServers(): iterable
    {
        yield 'host injection' => ['evil.example/#'];
        yield 'dot' => ['server5.evil'];
        yield 'empty' => [''];
        yield 'leading dash' => ['-server'];
    }

    #[DataProvider('invalidServers')]
    public function testRejectsInvalidServer(string $server): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Chat($server, 'testchat', null, null, null, $this->client());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCids(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['ab'];
        yield 'path' => ['testchat/../x'];
        yield 'ends with an underscore' => ['testchat_'];
    }

    #[DataProvider('invalidCids')]
    public function testRejectsInvalidCid(string $cid): void
    {
        $client = $this->client();
        try {
            new Chat('server5', $cid, null, null, null, $client);
            self::fail('no exception');
        } catch (\InvalidArgumentException) {
            self::assertCount(0, $this->history, 'Webkicks is not asked');
        }
    }

    public function testCidInLowerCase(): void
    {
        $client = $this->client();
        $this->mock->append(new Response(200), new Response(200));

        $chat = new Chat('server5', 'TestChat', null, null, null, $client);
        self::assertSame('testchat', $chat->getCid());
        self::assertSame('https://server5.webkicks.de/testchat', (string) $this->request(0)->getUri());

        $chat->setCid('OtherChat');
        self::assertSame('otherchat', $chat->getCid());
    }

    public function testCallWkPostsCredentialsAndDecodesJson(): void
    {
        $chat = $this->chat(null, self::json(['foo' => 'bar']));

        $result = $chat->callWK('get_settings', 'param');

        self::assertEquals((object) ['foo' => 'bar'], $result);
        self::assertSame('POST', $this->request(1)->getMethod());
        self::assertSame('https://server5.webkicks.de/testchat/api', (string) $this->request(1)->getUri());
        self::assertSame(
            ['job' => 'get_settings', 'cid' => 'testchat', 'user' => 'bot', 'pass' => 'secret', 'message' => 'param'],
            $this->formData(1)
        );
    }

    public function testCallWkSendsLowerCaseUsername(): void
    {
        $client = $this->client();
        $this->mock->append(new Response(200), self::json(['sid' => 'abc123']));
        $chat = new Chat('server5', 'testchat', 'MyBÖT', 'secret', null, $client);

        self::assertSame('abc123', $chat->getApiSid());
        self::assertSame('myböt', $this->formData(1)['user']);
    }

    public function testCallWkConvertsLatin1Responses(): void
    {
        $body = mb_convert_encoding('{"admins":["Jürgen"]}', 'ISO-8859-1', 'UTF-8');
        $chat = $this->chat(null, new Response(200, ['Content-Type' => 'text/html; charset=ISO-8859-1'], $body));

        self::assertEquals((object) ['admins' => ['Jürgen']], $chat->callWK('get_teamlist_json'));
    }

    public function testCallWkKeepsUtf8Responses(): void
    {
        $chat = $this->chat(null, self::json(['admins' => ['Jürgen']]));

        self::assertEquals((object) ['admins' => ['Jürgen']], $chat->callWK('get_teamlist_json'));
    }

    public function testCallWkWithoutCredentials(): void
    {
        $chat = $this->chat(null, self::json([]));

        $chat->callWK('get_settings', null, false);

        self::assertSame(['job' => 'get_settings', 'cid' => 'testchat'], $this->formData(1));
    }

    public function testCallWkThrowsOnInvalidJson(): void
    {
        $chat = $this->chat(null, new Response(200, [], 'Fehler: kaputt'));

        $this->expectException(ApiException::class);
        $chat->callWK('get_settings');
    }

    public function testCallWkThrowsOnServerError(): void
    {
        $chat = $this->chat(null, new Response(500));

        $this->expectException(ApiException::class);
        $chat->callWK('get_settings');
    }

    public function testCallWkThrowsChatNotFoundForWkError(): void
    {
        $xml = mb_convert_encoding(
            "<?xml version=\"1.0\" encoding=\"ISO-8859-1\" standalone=\"yes\"?>\n<wkerror>\n"
            . "     <errorstring>Chat existiert nicht.</errorstring>\n</wkerror>\n",
            'ISO-8859-1',
            'UTF-8'
        );
        $chat = $this->chat(null, new Response(200, ['Content-Type' => 'text/xml; charset=ISO-8859-1'], $xml));

        $this->expectException(ChatNotFoundException::class);
        $chat->getApiSid();
    }

    public function testCallWkThrowsApiExceptionWithTheMessageOfOtherWkErrors(): void
    {
        $xml = '<wkerror><errorstring>Gesperrt &amp; zu</errorstring></wkerror>';
        $chat = $this->chat(null, new Response(200, [], $xml));

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('The API returned an error: Gesperrt & zu');
        $chat->callWK('get_settings');
    }

    public function testGetApiSid(): void
    {
        $chat = $this->chat(null, self::json(['sid' => 'abc123']));

        self::assertSame('abc123', $chat->getApiSid());
    }

    public function testGetApiSidReturnsNullWhenCredentialsAreRejected(): void
    {
        $chat = $this->chat(null, self::json(['error' => 'wrong password']));

        self::assertNull($chat->getApiSid());
    }

    public function testCheckUserFetchesSidAndRecognizesValidCredentials(): void
    {
        $chat = $this->chat(
            null,
            self::json(['sid' => 'abc123']),
            new Response(200, [], '<html>Fehler: Timeout. Bitte neu einloggen.</html>')
        );

        self::assertSame(Constants::USER_CREDENTIALS_CORRECT, $chat->checkUser());
        self::assertSame('abc123', $chat->getSid());
        self::assertSame(
            'https://server5.webkicks.de/testchat/index/Bot/abc123/start/main',
            (string) $this->request(2)->getUri()
        );
    }

    /** @return iterable<string, array{string, int}> */
    public static function checkUserPages(): iterable
    {
        yield 'not found' => ['Falscher Benutzername!', Constants::USER_NOT_FOUND];
        yield 'wrong password' => ['<a href="pass_remind">', Constants::USER_CREDENTIALS_INCORRECT];
        yield 'wrong password (real page)' => [
            '<title>Fehler</title>Fehler: Das angegebene Passwort ist nicht korrekt! <a href="/x/pass_remind/">',
            Constants::USER_CREDENTIALS_INCORRECT,
        ];
        yield 'logged in' => ['<title>Chat-Input</title>', Constants::USER_CREDENTIALS_CORRECT_AND_LOGGED_IN];
        yield 'timeout with password link' => [
            'Fehler: Timeout. Bitte neu einloggen. <a href="pass_remind">',
            Constants::USER_CREDENTIALS_CORRECT,
        ];
        yield 'unknown page' => ['<html>Wartungsarbeiten</html>', Constants::USER_STATUS_UNKNOWN];
    }

    #[DataProvider('checkUserPages')]
    public function testCheckUserInterpretsPage(string $page, int $expected): void
    {
        $chat = $this->chat('knownsid', new Response(200, [], $page));

        self::assertSame($expected, $chat->checkUser());
    }

    public function testCheckUserWithoutSidMeansIncorrectCredentials(): void
    {
        $chat = $this->chat(null, self::json(['error' => 'wrong password']));

        self::assertSame(Constants::USER_CREDENTIALS_INCORRECT, $chat->checkUser());
        self::assertCount(2, $this->history);
    }

    public function testCheckUserEncodesPathSegments(): void
    {
        $client = $this->client();
        $this->mock->append(new Response(200), new Response(200, [], '<title>Chat-Input</title>'));
        $chat = new Chat('server5', 'testchat', 'a/b?c', 'secret', 's#d', $client);

        $chat->checkUser();

        self::assertSame(
            'https://server5.webkicks.de/testchat/index/a%2Fb%3Fc/s%23d/start/main',
            (string) $this->request(1)->getUri()
        );
    }

    public function testSendMessageSendsUtf8(): void
    {
        $chat = $this->chat('knownsid', new Response(204));

        self::assertTrue($chat->sendMessage('Grüße 😀'));

        self::assertSame('https://server5.webkicks.de/cgi-bin/chat.cgi', (string) $this->request(1)->getUri());
        self::assertSame(
            ['cid' => 'testchat', 'user' => 'Bot', 'pass' => 'knownsid', 'message' => 'Grüße 😀'],
            $this->formData(1)
        );
    }

    /** @return iterable<string, array{string}> */
    public static function refusalPages(): iterable
    {
        yield 'not logged in' => ['<html><body>Fehler: Timeout. Bitte neu einloggen.</body></html>'];
        yield 'too long' => ['<html><body>Fehler: fs54SdFsA.</body></html>'];
    }

    #[DataProvider('refusalPages')]
    public function testSendMessageReportsRefusal(string $page): void
    {
        $chat = $this->chat('knownsid', new Response(200, [], $page));

        self::assertFalse($chat->sendMessage('hallo'));
    }

    public function testLogout(): void
    {
        $chat = $this->chat(
            'knownsid',
            new Response(200, [], '<html>bye, Bot</html>'),
            new Response(200, [], '<html>Fehler: Timeout. Bitte neu einloggen.</html>')
        );

        self::assertTrue($chat->logout());
        self::assertSame('/exit', $this->formData(1)['message']);
        self::assertFalse($chat->logout());
    }

    public function testSendMessageAcceptsZero(): void
    {
        $chat = $this->chat('knownsid', new Response(200));

        self::assertTrue($chat->sendMessage('0'));
        self::assertSame('0', $this->formData(1)['message']);
    }

    public function testSendMessageIgnoresEmptyMessage(): void
    {
        $chat = $this->chat('knownsid');

        self::assertFalse($chat->sendMessage(''));
        self::assertCount(1, $this->history);
    }

    public function testSendMessageFailsWithoutSid(): void
    {
        $chat = $this->chat(null, self::json([]));

        self::assertFalse($chat->sendMessage('hallo'));
        self::assertCount(2, $this->history);
    }

    public function testLogin(): void
    {
        $chat = $this->chat(
            null,
            new Response(200, [], '<html>chat</html>'),
            new Response(200, [], 'Fehler: falsches Passwort')
        );

        self::assertTrue($chat->login());
        self::assertSame('https://server5.webkicks.de/testchat/', (string) $this->request(1)->getUri());
        self::assertSame(['cid' => 'testchat', 'user' => 'Bot', 'pass' => 'secret', 'job' => 'ok'], $this->formData(1));
        self::assertFalse($chat->login());
    }

    public function testLoginFailsWhenRedirectedAwayFromTheChat(): void
    {
        $chat = $this->chat(
            null,
            new Response(301, ['Location' => 'https://www.webkicks.de/']),
            new Response(200, [], '<html>Webkicks</html>')
        );

        self::assertFalse($chat->login());
    }

    public function testSetServerChangesTargetHostAndResetsSid(): void
    {
        $chat = $this->chat('knownsid', self::json(['sid' => 'newsid']));

        $chat->setServer('server2');
        self::assertNull($chat->getSid());
        $chat->getApiSid();

        self::assertSame('https://server2.webkicks.de/testchat/api', (string) $this->request(1)->getUri());
    }

    public function testSetPasswordResetsSid(): void
    {
        $chat = $this->chat('knownsid');

        $chat->setPassword('other');

        self::assertNull($chat->getSid());
    }

    public function testGetToplistSortsByOnlineTime(): void
    {
        $chat = $this->chat(null, self::json([
            'alice' => ['totalseconds' => 10],
            'bob' => ['totalseconds' => 300],
            'carol' => ['totalseconds' => 20],
        ]));

        $toplist = $chat->getToplist();

        self::assertSame(['bob', 'carol', 'alice'], array_keys($toplist));
        self::assertSame(300, $toplist['bob']->totalseconds);
    }

    public function testGetTeamRenamesHauptadmin(): void
    {
        $chat = $this->chat(null, self::json(['hauptadmin' => 'Boss', 'admins' => ['Anna'], 'mods' => ['Mo']]));

        $team = $chat->getTeam();

        self::assertSame('Boss', $team->founder);
        self::assertFalse(isset($team->hauptadmin));
        self::assertSame(['Anna'], $team->admins);
    }

    public function testPrivilegesAreCaseInsensitiveAndHierarchical(): void
    {
        $chat = $this->chat(null, self::json(['hauptadmin' => 'Boss', 'admins' => ['Anna'], 'mods' => ['Mo']]));

        self::assertTrue($chat->isFounder('boss'));
        self::assertTrue($chat->hasAdminPrivileges('BOSS'));
        self::assertTrue($chat->hasAdminPrivileges('anna'));
        self::assertFalse($chat->hasAdminPrivileges('mo'));
        self::assertTrue($chat->hasModPrivileges('Mo'));
        self::assertTrue($chat->hasModPrivileges('Anna'));
        self::assertFalse($chat->hasModPrivileges('guest'));
        // the team list is fetched once
        self::assertCount(2, $this->history);
    }

    public function testPrivilegesWithMissingTeamEntries(): void
    {
        $chat = $this->chat(null, self::json(['hauptadmin' => 'Boss']));

        self::assertFalse($chat->hasModPrivileges('someone'));
    }

    public function testPrivilegesIgnoreEntriesThatArentNames(): void
    {
        $chat = $this->chat(
            null,
            self::json(['hauptadmin' => ['x'], 'admins' => [['name' => 'Anna'], 'Bert'], 'mods' => [1, null]])
        );

        self::assertFalse($chat->hasModPrivileges('anna'));
        self::assertTrue($chat->hasAdminPrivileges('bert'));
    }

    public function testConstructorRejectsOffOriginRedirectToSamePath(): void
    {
        $client = $this->client();
        $this->mock->append(
            new Response(302, ['Location' => 'https://evil.example/testchat/']),
            new Response(200)
        );

        $this->expectException(ChatNotFoundException::class);
        new Chat('server5', 'testchat', null, null, null, $client);
    }

    /** @return iterable<string, array{list<Response|\Throwable>, ChatState}> */
    public static function chatStates(): iterable
    {
        yield 'known chat after canonical redirect' => [
            [
                new Response(301, ['Location' => 'https://server5.webkicks.de/testchat/']),
                new Response(200, [], '<title>testchat</title>'),
            ],
            ChatState::Ok,
        ];
        yield 'known chat without redirect' => [
            [new Response(200, [], '<title>testchat</title>')],
            ChatState::Ok,
        ];
        yield 'locked chat' => [
            [
                new Response(301, ['Location' => 'https://server5.webkicks.de/testchat/']),
                new Response(200, [], '<html>Chat gesperrt.</html>'),
            ],
            ChatState::Locked,
        ];
        yield 'missing chat (404)' => [
            [new Response(404)],
            ChatState::Missing,
        ];
        yield 'missing chat redirected to Webkicks start page' => [
            [
                new Response(301, ['Location' => 'https://www.webkicks.de/']),
                new Response(200, [], '<title>Webkicks</title>'),
            ],
            ChatState::Missing,
        ];
        yield 'missing chat redirected to another chat' => [
            [
                new Response(301, ['Location' => 'https://server5.webkicks.de/otherchat/']),
                new Response(200, [], '<title>otherchat</title>'),
            ],
            ChatState::Missing,
        ];
        yield 'loopback fake server with custom client' => [
            [
                new Response(301, ['Location' => 'http://127.0.0.1/__webkicks/5/testchat/']),
                new Response(200, [], '<title>testchat</title>'),
            ],
            ChatState::Ok,
        ];
        yield 'off-origin redirect is unknown' => [
            [
                new Response(302, ['Location' => 'https://evil.example/testchat/']),
                new Response(200, [], '<title>testchat</title>'),
            ],
            ChatState::Unknown,
        ];
        yield 'off-origin redirect to root is unknown' => [
            [
                new Response(302, ['Location' => 'https://evil.example/']),
                new Response(200, [], '<title>evil</title>'),
            ],
            ChatState::Unknown,
        ];
        yield 'server error (503)' => [
            [new Response(503)],
            ChatState::Unknown,
        ];
        yield 'rate limit (429)' => [
            [new Response(429)],
            ChatState::Unknown,
        ];
        yield 'network error' => [
            [new ConnectException('timeout', new Request('GET', 'https://server5.webkicks.de/testchat'))],
            ChatState::Unknown,
        ];
    }

    /** @param list<Response|\Throwable> $responses */
    #[DataProvider('chatStates')]
    public function testStateClassifiesResponses(array $responses, ChatState $expected): void
    {
        $client = $this->client();
        $this->mock->append(...$responses);

        self::assertSame($expected, Chat::state('server5', 'TestChat', $client));
        self::assertSame('GET', $this->request(0)->getMethod());
        self::assertSame('https://server5.webkicks.de/testchat', (string) $this->request(0)->getUri());
    }

    public function testStateRejectsInvalidServerAndChatName(): void
    {
        $client = $this->client();
        try {
            Chat::state('bad.server', 'testchat', $client);
            self::fail('Expected InvalidArgumentException for invalid server');
        } catch (\InvalidArgumentException) {
        }

        try {
            Chat::state('server5', 'ab', $client);
            self::fail('Expected InvalidArgumentException for invalid chat name');
        } catch (\InvalidArgumentException) {
        }
        self::assertCount(0, $this->history);
    }

    /** @return iterable<string, array{list<Response|\Throwable>, ?int}> */
    public static function onlineCountResponses(): iterable
    {
        yield 'zero' => [[new Response(200, [], '0')], 0];
        yield 'trimmed number' => [[new Response(200, [], " 42\n")], 42];
        yield 'unknown chat text' => [[new Response(200, [], 'Ungültiger Chatname')], null];
        yield 'empty body' => [[new Response(200, [], '')], null];
        yield 'negative number' => [[new Response(200, [], '-1')], null];
        yield 'not found' => [[new Response(404)], null];
        yield 'server error' => [[new Response(503)], null];
        yield 'redirect to Webkicks start page' => [
            [
                new Response(301, ['Location' => 'https://www.webkicks.de/']),
                new Response(200, [], '12'),
            ],
            null,
        ];
        yield 'off-origin redirect' => [
            [
                new Response(302, ['Location' => 'https://evil.example/testchat/active/text']),
                new Response(200, [], '12'),
            ],
            null,
        ];
        yield 'network error' => [
            [new ConnectException('timeout', new Request('GET', 'https://server5.webkicks.de/testchat/active/text'))],
            null,
        ];
    }

    /** @param list<Response|\Throwable> $responses */
    #[DataProvider('onlineCountResponses')]
    public function testOnlineCount(array $responses, ?int $expected): void
    {
        $client = $this->client();
        $this->mock->append(...$responses);

        self::assertSame($expected, Chat::onlineCount('server5', 'TestChat', $client));
        self::assertSame('GET', $this->request(0)->getMethod());
        self::assertSame('https://server5.webkicks.de/testchat/active/text', (string) $this->request(0)->getUri());
    }

    public function testGetOnlineCountUsesChatServerAndCid(): void
    {
        $chat = $this->chat(null, new Response(200, [], '7'));

        self::assertSame(7, $chat->getOnlineCount());
        self::assertSame('https://server5.webkicks.de/testchat/active/text', (string) $this->request(1)->getUri());
    }

    public function testOnlineCountRejectsInvalidServerAndChatName(): void
    {
        $client = $this->client();
        try {
            Chat::onlineCount('bad.server', 'testchat', $client);
            self::fail('Expected InvalidArgumentException for invalid server');
        } catch (\InvalidArgumentException) {
        }

        try {
            Chat::onlineCount('server5', 'ab', $client);
            self::fail('Expected InvalidArgumentException for invalid chat name');
        } catch (\InvalidArgumentException) {
        }
        self::assertCount(0, $this->history);
    }
}
