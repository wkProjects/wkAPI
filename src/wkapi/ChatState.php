<?php

declare(strict_types=1);

namespace wkprojects\wkapi;

/**
 * Status of a Webkicks chat as returned by Chat::state().
 */
enum ChatState: string
{
    case Ok = 'ok';
    case Missing = 'missing';
    case Locked = 'locked';
    case Unknown = 'unknown';
}
