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
arguments (e.g. a server name that isn't a host name label) throw `\InvalidArgumentException`.

`getApiSid()` returns `null` if Webkicks rejects the credentials. `checkUser()` returns one of the
`Constants::USER_*` values, `USER_STATUS_UNKNOWN` if the chat page could not be interpreted.
`login()`, `logout()` and `sendMessage()` return `false` if Webkicks refuses them. Messages are sent
as UTF-8; Webkicks accepts up to 820 bytes.

For tests, pass your own Guzzle client (e.g. with a `MockHandler`) as the sixth constructor
argument. Requests use absolute URLs, so the client needs no `base_uri`.

## Development

```sh
composer install
composer test     # PHPUnit
composer analyse  # PHPStan
composer cs       # PHP_CodeSniffer (PSR-12)
```
