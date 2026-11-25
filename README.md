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
} catch (ChatNotFoundException $e) {
    // the chat doesn't exist
} catch (WkApiException $e) {
    // Webkicks could not be reached
}

if ($chat->checkUser() === Constants::USER_CREDENTIALS_CORRECT) {
    $chat->sendMessage('Hallo!');
}
```

The constructor checks that the chat exists (one HEAD request). All failures caused by Webkicks
(network errors, HTTP errors, invalid JSON) are thrown as subclasses of
`wkprojects\wkapi\Exception\WkApiException`, which extends `\RuntimeException`. Malformed
arguments (e.g. a server name that isn't a host name label) throw `\InvalidArgumentException`.

`getApiSid()` returns `null` if Webkicks rejects the credentials. `checkUser()` returns one of the
`Constants::USER_*` values, `USER_STATUS_UNKNOWN` if the chat page could not be interpreted.

For tests, pass your own Guzzle client (e.g. with a `MockHandler`) as the sixth constructor
argument. Requests use absolute URLs, so the client needs no `base_uri`.

## Development

```sh
composer install
composer test     # PHPUnit
composer analyse  # PHPStan
composer cs       # PHP_CodeSniffer (PSR-12)
```
