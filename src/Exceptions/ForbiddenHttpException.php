<?php

namespace App\Exceptions;

class ForbiddenHttpException extends HttpException
{
    public function __construct(string $message = 'Keine Berechtigung', array $headers = [])
    {
        parent::__construct(403, $message, $headers);
    }
}
