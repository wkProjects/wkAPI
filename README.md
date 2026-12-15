# wkAPI

PHP client for the API of [Webkicks](https://www.webkicks.de) chats.

## Usage

```php
use wkprojects\wkapi\Chat;
use wkprojects\wkapi\Constants;
use wkprojects\wkapi\Exception\ChatNotFoundException;
use wkprojects\wkapi\Exception\WkApiException;

try {
    $chat = new Chat('server5', 'mychat', 'MyBot', 'password');

    // USER_CREDENTIALS_CORRECT: the credentials are right, but the account isn't in the chat
    $status = $chat->checkUser();
    $loggedIn = $status === Constants::USER_CREDENTIALS_CORRECT_AND_LOGGED_IN
        || ($status === Constants::USER_CREDENTIALS_CORRECT && $chat->login());

    if ($loggedIn && !$chat->sendMessage('Hallo!')) {
        // Webkicks refused the message, e.g. because it is longer than 820 bytes
    }
} catch (ChatNotFoundException $e) {
    // the chat doesn't exist
} catch (WkApiException $e) {
    // Webkicks could not be reached or answered with an error
}
```

The constructor checks that the chat exists (one HEAD request). All failures caused by Webkicks
(network errors, HTTP errors, error answers, invalid JSON) are thrown as subclasses of
`wkprojects\wkapi\Exception\WkApiException`, which extends `\RuntimeException`. Malformed
arguments (a server name that isn't a host name label, a chat name that isn't one) throw
`\InvalidArgumentException`.

`getApiSid()` returns `null` if Webkicks rejects the credentials. `checkUser()` returns one of the
`Constants::USER_*` values, `USER_STATUS_UNKNOWN` if the chat page could not be interpreted.
`login()`, `logout()` and `sendMessage()` return `false` if Webkicks refuses them. Messages are sent
as UTF-8; Webkicks accepts up to 820 bytes.

### Chat status and online count (no credentials)

```php
use wkprojects\wkapi\Chat;
use wkprojects\wkapi\ChatState;

$state = Chat::state('server5', 'mychat');        // ChatState::Ok | Missing | Locked | Unknown
$online = Chat::onlineCount('server5', 'mychat'); // int|null (also $chat->getOnlineCount())
```

`Chat::state()` checks whether a chat exists or is locked (`"Chat gesperrt."`) in one GET request without
constructing a `Chat`. `Chat::onlineCount()` reads `/<chat>/active/text` and returns `null` if the chat
doesn't exist or Webkicks didn't return a number. Both accept a custom Guzzle client and timeout.

### Chat names

`ChatName` checks chat names without asking Webkicks. Webkicks' rule: 3 to 20 characters, only letters,
digits, `-` and `_`, starting and ending with a letter or digit. Webkicks creates chats in lower case, so the
lower-case name is canonical; use it to store, compare and request chats.

```php
use wkprojects\wkapi\ChatName;

ChatName::normalize('Kaffee_Klatsch'); // 'kaffee_klatsch'
ChatName::normalize('ab');             // null: not a chat name
ChatName::isValid('kaffee-');          // false
ChatName::PATTERN;                     // regex fragment for a name in any case, e.g. inside an address
ChatName::CANONICAL_PATTERN;           // anchored regex for a stored name in lower case, e.g. a CHECK constraint
```

`ChatAddress` reads what people enter in a form, the chat's name or its address, and returns the canonical name
and the server number if the input contains one. `null` means there is no chat name in it.

```php
use wkprojects\wkapi\ChatAddress;

ChatAddress::parse(' Kaffee/ ')->name;                           // 'kaffee', ->server is null
ChatAddress::parse('https://server2.webkicks.de/Kaffee/')->name; // 'kaffee', ->server is 2
ChatAddress::parse('https://example.org/kaffee');                // null
```

If the form also has a field for the server, compare it with `->server`: the address may belong to another one.

`Chat` takes the chat name in any case, uses it in lower case (`getCid()`) and throws
`\InvalidArgumentException` for anything that isn't a chat name, before any request.

For tests, pass your own Guzzle client (e.g. with a `MockHandler`) as the sixth constructor
argument. Requests use absolute URLs, so the client needs no `base_uri`.

## Development

```sh
composer install
composer test     # PHPUnit
composer analyse  # PHPStan
composer cs       # PHP_CodeSniffer (PSR-12)
```
