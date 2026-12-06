<?php

declare(strict_types=1);

namespace wkprojects\wkapi;

/**
 * The name of a Webkicks chat (its CID, as in https://server1.webkicks.de/<name>/).
 *
 * Webkicks' rule: 3 to 20 characters, only letters, digits, "-" and "_", starting and ending with a letter or
 * digit. Webkicks creates every chat in lower case, and a chat exists in one capitalisation only, so the
 * lower-case name is canonical: store, compare and request chats with the name normalize() returns. Some
 * addresses in other case work too, which is why names in any case are accepted and lower-cased.
 */
final class ChatName
{
    /**
     * A chat name in any case, for use inside a larger regular expression (no delimiters, anchors or groups),
     * e.g. to find the chat in an address. Lower-case what it matches, or pass it to normalize().
     */
    public const PATTERN = '[a-zA-Z0-9][a-zA-Z0-9_-]{1,18}[a-zA-Z0-9]';

    /** A chat name in its canonical form (lower case), anchored: for checks on stored names, e.g. in a database */
    public const CANONICAL_PATTERN = '^[a-z0-9][a-z0-9_-]{1,18}[a-z0-9]$';

    private function __construct()
    {
    }

    /** Whether $name is a chat name, in any case. Doesn't ask Webkicks whether the chat exists. */
    public static function isValid(string $name): bool
    {
        return preg_match('/^' . self::PATTERN . '$/D', $name) === 1;
    }

    /**
     * The canonical (lower-case) form of a chat name, or null if $name isn't one. Leading and trailing whitespace
     * is not removed: trim input first.
     */
    public static function normalize(string $name): ?string
    {
        return self::isValid($name) ? strtolower($name) : null;
    }
}
