<?php

namespace App\Exceptions;

class TooManyRequestsHttpException extends HttpException
{
    public function __construct(string $message = 'Zu viele Versuche', array $headers = [])
    {
        parent::__construct(429, $message, $headers);
    }
}
