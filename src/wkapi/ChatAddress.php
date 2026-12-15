<?php

declare(strict_types=1);

namespace wkprojects\wkapi;

/**
 * A chat as someone enters it, e.g. in a form: its name or its address. Use this for input from people, and
 * ChatName for names that are expected to be nothing but a name.
 */
final class ChatAddress
{
    /**
     * @param ?int   $server number of the server (1 for server1.webkicks.de), null if the input names none
     * @param string $name   the chat name in its canonical form (see ChatName)
     */
    private function __construct(
        public readonly ?int $server,
        public readonly string $name
    ) {
    }

    /**
     * Accepts the bare name, or the chat's address with or without "https://" and the server, each with or without
     * slashes and whitespace around it and a path after the name ("server1.webkicks.de/kaffee/chat_st/"). In any
     * case; the name is lower-cased.
     *
     * Doesn't ask Webkicks whether the server or the chat exists. If the server is also chosen separately, compare
     * it with $server: the address may belong to another one.
     *
     * @return ?self null if the input contains no valid chat name
     */
    public static function parse(string $input): ?self
    {
        $input = trim($input);
        $server = null;
        if (preg_match('~^(?:https?://)?(?:server([0-9])\.)?webkicks\.de/(.*)$~i', $input, $m) === 1) {
            $server = $m[1] !== '' ? (int) $m[1] : null;
            $input = $m[2];
        }
        $name = ChatName::normalize(explode('/', trim($input, '/'))[0]);
        return $name === null ? null : new self($server, $name);
    }
}
