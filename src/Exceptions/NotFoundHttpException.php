<?php

namespace App\Exceptions;

class NotFoundHttpException extends HttpException
{
    public function __construct(string $message = 'Seite nicht gefunden', array $headers = [])
    {
        parent::__construct(404, $message, $headers);
    }
}
