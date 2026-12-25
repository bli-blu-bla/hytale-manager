<?php

namespace App\Exceptions;

class TokenMismatchException extends HttpException
{
    public function __construct(string $message = 'Sitzung abgelaufen', array $headers = [])
    {
        parent::__construct(419, $message, $headers);
    }
}
