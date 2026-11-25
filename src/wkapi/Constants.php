<?php

declare(strict_types=1);

namespace wkprojects\wkapi;

/**
 * Return values of Chat::checkUser().
 */
abstract class Constants
{
    /** The chat page could not be interpreted (e.g. Webkicks changed its markup). */
    public const USER_STATUS_UNKNOWN = -1;
    public const USER_NOT_FOUND = 0;
    public const USER_CREDENTIALS_INCORRECT = 1;
    public const USER_CREDENTIALS_CORRECT = 2;
    public const USER_CREDENTIALS_CORRECT_AND_LOGGED_IN = 3;
}
