<?php

namespace App\Hytale;

/** An action that was refused; the message is meant for the user. */
class ServerException extends \RuntimeException
{
    /** @param ?string $staged version whose installation has to be confirmed first */
    public function __construct(string $message, public readonly ?string $staged = null)
    {
        parent::__construct($message);
    }
}
