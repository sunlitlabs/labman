<?php

namespace App\Coolify;

use RuntimeException;

/** A problem talking to Coolify or GitHub, in words safe to show (never containing a token). */
class CoolifyException extends RuntimeException
{
    /**
     * @param  ?int  $status  the HTTP status, null when the server could not be reached
     * @param  ?int  $retryAfter  seconds the server asked us to wait
     */
    public function __construct(string $message, public readonly ?int $status = null, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
