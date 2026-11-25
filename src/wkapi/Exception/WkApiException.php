<?php

declare(strict_types=1);

namespace wkprojects\wkapi\Exception;

/**
 * Base class of all exceptions thrown by wkAPI because of Webkicks
 * (network errors, unexpected responses, unknown chats).
 */
class WkApiException extends \RuntimeException
{
}
