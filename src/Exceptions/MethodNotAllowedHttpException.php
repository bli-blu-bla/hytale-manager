<?php

namespace App\Exceptions;

class MethodNotAllowedHttpException extends HttpException
{
    public function __construct(string $message = 'Methode nicht erlaubt', array $headers = [])
    {
        parent::__construct(405, $message, $headers);
    }
}
