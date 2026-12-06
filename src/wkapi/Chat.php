<?php

declare(strict_types=1);

namespace wkprojects\wkapi;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\TransferStats;
use Psr\Http\Message\UriInterface;
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\ChatNotFoundException;

class Chat
{
    private string $server;
    private string $cid;
    private ?string $username;
    private ?string $password;
    private ?string $sid;

    private ClientInterface $httpClient;
    private ?\stdClass $teamlist = null;

    /**
     * @param string $server      Webkicks server, e.g. "server5"
     * @param string $cid         chat id (the path of the chat, e.g. "mychat"); see ChatName, used in lower case
     * @param ClientInterface|null $httpClient custom HTTP client, e.g. for tests;
     *                            requests are made with absolute URLs
     *
     * @throws \InvalidArgumentException if server or cid are malformed (cid: not a ChatName)
     * @throws ChatNotFoundException     if Webkicks doesn't know the chat
     * @throws ApiException              if Webkicks could not be reached or answered with another error
     */
    public function __construct(
        string $server,
        string $cid,
        ?string $username = null,
        ?string $password = null,
        ?string $sid = null,
        ?ClientInterface $httpClient = null
    ) {
        $this->setServer($server);
        $this->setCid($cid);
        $this->username = $username;
        $this->password = $password;
        $this->sid = $sid;

        $this->httpClient = $httpClient ?? new Client([
            'timeout' => 10,
            'connect_timeout' => 5,
            'headers' => ['User-Agent' => 'wkAPI'],
        ]);

        // Webkicks answers /<chat> with 404 for unknown chats; known chats redirect to /<chat>/
        $finalUri = null;
        try {
            $this->httpClient->request('HEAD', $this->url('/' . rawurlencode($this->cid)), self::trackUri($finalUri));
        } catch (ClientException $e) {
            if ($e->getResponse()->getStatusCode() === 404) {
                throw new ChatNotFoundException('The chat could not be found', 0, $e);
            }
            throw new ApiException('The chat could not be reached', 1, $e);
        } catch (GuzzleException $e) {
            throw new ApiException('The chat could not be reached', 1, $e);
        }
        if (!$this->isChatUri($finalUri)) {
            throw new ChatNotFoundException('The chat could not be found');
        }
    }

    public function getServer(): string
    {
        return $this->server;
    }

    public function setServer(string $server): void
    {
        // the server becomes part of the host name, so only allow a single DNS label
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/i', $server) !== 1) {
            throw new \InvalidArgumentException("Invalid server '{$server}'");
        }
        $this->server = $server;
        $this->sid = null;
        $this->teamlist = null;
    }

    public function getCid(): string
    {
        return $this->cid;
    }

    /**
     * @param string $cid a chat name (see ChatName) in any case; stored in lower case, the canonical form
     *
     * @throws \InvalidArgumentException if $cid isn't a chat name
     */
    public function setCid(string $cid): void
    {
        $this->cid = ChatName::normalize($cid)
            ?? throw new \InvalidArgumentException("Invalid chat id '{$cid}'");
        $this->sid = null;
        $this->teamlist = null;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): void
    {
        $this->username = $username;
        $this->sid = null;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
        $this->sid = null;
    }

    public function getSid(): ?string
    {
        return $this->sid;
    }

    public function setSid(string $sid): void
    {
        $this->sid = $sid;
    }

    /**
     * Calls the JSON API of the chat.
     *
     * @return mixed the decoded JSON response (objects as \stdClass)
     *
     * @throws ChatNotFoundException if Webkicks says the chat doesn't exist
     * @throws ApiException          if the request fails, Webkicks reports another error as XML
     *                               or the response isn't JSON
     */
    public function callWK(string $method, ?string $parameter = null, bool $withCredentials = true): mixed
    {
        $postData = [
            'job' => $method,
            'cid' => $this->cid,
        ];
        if ($withCredentials) {
            // get_sid only accepts the account name in lower case
            $postData['user'] = $this->username === null ? null : mb_strtolower($this->username, 'UTF-8');
            $postData['pass'] = $this->password;
        }
        if ($parameter !== null) {
            $postData['message'] = $parameter;
        }

        $body = $this->request('POST', '/' . rawurlencode($this->cid) . '/api', ['form_params' => $postData]);
        // the API declares ISO-8859-1; keep bodies that already are valid UTF-8 (ASCII included)
        if (!mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'ISO-8859-1');
        }
        // some errors come as XML: <wkerror><errorstring>Chat existiert nicht.</errorstring></wkerror>
        if (preg_match('@<wkerror>.*?<errorstring>(.*?)</errorstring>@s', $body, $m) === 1) {
            $error = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if ($error === 'Chat existiert nicht.') {
                throw new ChatNotFoundException('The chat could not be found');
            }
            throw new ApiException("The API returned an error: {$error}", 1);
        }

        try {
            return json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ApiException('The API returned an invalid response', 1, $e);
        }
    }

    /**
     * @return array<array-key, \stdClass> users sorted by online time, longest first
     */
    public function getToplist(): array
    {
        $toplist = (array) $this->callWK('get_toplist');
        uasort($toplist, static fn ($a, $b): int => ($b->totalseconds ?? 0) <=> ($a->totalseconds ?? 0));
        return $toplist;
    }

    /**
     * @return string|null the session id, or null if the credentials were not accepted
     */
    public function getApiSid(): ?string
    {
        $response = $this->callWK('get_sid');
        if (!is_object($response) || !isset($response->sid) || !is_scalar($response->sid) || $response->sid === '') {
            return null;
        }
        return (string) $response->sid;
    }

    public function getReplacers(): mixed
    {
        return $this->callWK('get_replacers');
    }

    public function getSettings(): mixed
    {
        return $this->callWK('get_settings');
    }

    /**
     * @return \stdClass with the properties founder, admins and mods
     */
    public function getTeam(): \stdClass
    {
        $teamlist = $this->callWK('get_teamlist_json');
        if (!$teamlist instanceof \stdClass) {
            throw new ApiException('The API returned an invalid team list');
        }
        $teamlist->founder = $teamlist->hauptadmin ?? null;
        unset($teamlist->hauptadmin);
        $teamlist->admins = (array) ($teamlist->admins ?? []);
        $teamlist->mods = (array) ($teamlist->mods ?? []);
        return $teamlist;
    }

    public function getOnlineList(): mixed
    {
        return $this->callWK('get_onlinelist_json');
    }

    public function getAnnouncements(): mixed
    {
        return $this->callWK('get_announcements');
    }

    public function getAllUsers(): mixed
    {
        return $this->callWK('get_allusers');
    }

    public function getKickedUsers(): mixed
    {
        return $this->callWK('get_kickedusers');
    }

    public function getBannedUsers(): mixed
    {
        return $this->callWK('get_bannedusers');
    }

    public function getLockedUsers(): mixed
    {
        return $this->callWK('get_lockedusers');
    }

    public function getMutedUsers(): mixed
    {
        return $this->callWK('get_mutedusers');
    }

    public function getChannels(): mixed
    {
        return $this->callWK('get_channels');
    }

    public function getCmdLog(): mixed
    {
        return $this->callWK('get_cmdlog');
    }

    public function getRegLog(): mixed
    {
        return $this->callWK('get_reglog');
    }

    public function getInvalidPassLog(): mixed
    {
        return $this->callWK('get_invalidpasslog');
    }

    public function getDelLog(): mixed
    {
        return $this->callWK('get_dellog');
    }

    public function getUserdata(string $username): mixed
    {
        return $this->callWK('get_userdata', $username);
    }

    /**
     * Checks the credentials by opening the chat input frame.
     *
     * Without a session id, wrong credentials and unknown users both give USER_CREDENTIALS_INCORRECT:
     * get_sid answers both with the same error.
     *
     * @return int one of the Constants::USER_* values
     */
    public function checkUser(): int
    {
        if ($this->sid === null) {
            $this->sid = $this->getApiSid();
        }
        if ($this->sid === null) {
            return Constants::USER_CREDENTIALS_INCORRECT;
        }

        $response = $this->request('GET', sprintf(
            '/%s/index/%s/%s/start/main',
            rawurlencode($this->cid),
            rawurlencode((string) $this->username),
            rawurlencode($this->sid)
        ));

        // the specific pages first: the password page ("Das angegebene Passwort ist nicht korrekt!") links to
        // pass_remind, other pages might as well
        if (preg_match('@<title>Chat-Input</title>@i', $response) === 1) {
            return Constants::USER_CREDENTIALS_CORRECT_AND_LOGGED_IN;
        }
        if (preg_match('@Fehler: Timeout\. Bitte neu einloggen\.@i', $response) === 1) {
            return Constants::USER_CREDENTIALS_CORRECT;
        }
        if (preg_match('@Falscher Benutzername@i', $response) === 1) {
            return Constants::USER_NOT_FOUND;
        }
        if (preg_match('@pass_remind@i', $response) === 1) {
            return Constants::USER_CREDENTIALS_INCORRECT;
        }
        return Constants::USER_STATUS_UNKNOWN;
    }

    /**
     * @return bool false if Webkicks reported an error (e.g. wrong password) or doesn't know the chat
     */
    public function login(): bool
    {
        $data = ['cid' => $this->cid, 'user' => $this->username, 'pass' => $this->password, 'job' => 'ok'];
        $finalUri = null;
        $response = $this->request(
            'POST',
            '/' . rawurlencode($this->cid) . '/',
            ['form_params' => $data] + self::trackUri($finalUri)
        );

        // unknown chats redirect to the Webkicks start page
        return $this->isChatUri($finalUri) && preg_match('/Fehler:/', $response) !== 1;
    }

    /**
     * @return bool false if Webkicks refused the logout (e.g. the account isn't logged in)
     */
    public function logout(): bool
    {
        return $this->sendMessage('/exit');
    }

    /**
     * @param string $message UTF-8; Webkicks accepts up to 820 bytes and refuses longer messages as a whole
     *
     * @return bool false if the message is empty, no session id could be obtained or Webkicks refused the
     *              message (e.g. the account isn't logged in or the message is too long)
     */
    public function sendMessage(string $message): bool
    {
        if ($message === '') {
            return false;
        }
        if ($this->sid === null) {
            $this->sid = $this->getApiSid();
        }
        if ($this->sid === null) {
            return false;
        }
        $data = [
            'cid' => $this->cid,
            'user' => $this->username,
            'pass' => $this->sid,
            'message' => $message,
        ];
        $response = $this->request('POST', '/cgi-bin/chat.cgi', ['form_params' => $data]);

        // chat.cgi answers refusals with HTTP 200 and an error page:
        // "Fehler: Timeout. Bitte neu einloggen." or e.g. "Fehler: fs54SdFsA." for a message that is too long
        return preg_match('/Fehler:|Bitte neu einloggen/', $response) !== 1;
    }

    public function isFounder(string $username): bool
    {
        $founder = $this->team()->founder;
        return is_string($founder) && self::normalizeName($founder) === self::normalizeName($username);
    }

    public function hasAdminPrivileges(string $username): bool
    {
        return $this->isFounder($username)
            || self::containsName($this->team()->admins, $username);
    }

    public function hasModPrivileges(string $username): bool
    {
        return $this->hasAdminPrivileges($username)
            || self::containsName($this->team()->mods, $username);
    }

    private function team(): \stdClass
    {
        return $this->teamlist ??= $this->getTeam();
    }

    private static function normalizeName(string $name): string
    {
        return mb_strtolower($name, 'UTF-8');
    }

    /**
     * @param array<mixed> $names entries that aren't strings are ignored
     */
    private static function containsName(array $names, string $username): bool
    {
        $names = array_filter($names, is_string(...));
        return in_array(self::normalizeName($username), array_map(self::normalizeName(...), $names), true);
    }

    /**
     * Guzzle options that store the address of the last response (after redirects) in $finalUri.
     * Stays null if the client doesn't report transfer stats.
     *
     * @return array<string, mixed>
     */
    private static function trackUri(?UriInterface &$finalUri): array
    {
        return ['on_stats' => static function (TransferStats $stats) use (&$finalUri): void {
            $finalUri = $stats->getEffectiveUri();
        }];
    }

    /** Whether a response came from the chat's own address, not from a redirect away from it. */
    private function isChatUri(?UriInterface $uri): bool
    {
        if ($uri === null) {
            return true;
        }
        $path = strtolower(rtrim(rawurldecode($uri->getPath()), '/'));
        return str_ends_with($path, '/' . $this->cid);
    }

    private function url(string $path): string
    {
        return "https://{$this->server}.webkicks.de{$path}";
    }

    /**
     * @param array<string, mixed> $options Guzzle request options
     *
     * @throws ApiException
     */
    private function request(string $method, string $path, array $options = []): string
    {
        try {
            return (string) $this->httpClient->request($method, $this->url($path), $options)->getBody();
        } catch (GuzzleException $e) {
            throw new ApiException('The API call failed', 1, $e);
        }
    }
}
