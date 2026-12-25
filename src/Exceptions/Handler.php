<?php

namespace App\Exceptions;

use App\Hytale\ServerException;
use App\Procd\ProcdException;
use Whoops\Handler\PrettyPageHandler;
use Whoops\Run;

/**
 * Last stop for every uncaught exception. HttpExceptions become the matching
 * error page (or JSON); anything else is a 500 - shown by Whoops while
 * APP_DEBUG is on, logged and hidden otherwise.
 */
final class Handler
{
    public static function register(): void
    {
        set_exception_handler(self::handle(...));
    }

    public static function handle(\Throwable $e): void
    {
        // Refused actions; their message is meant for the user.
        $e = match (true) {
            $e instanceof ServerException => new HttpException(409, $e->getMessage(), previous: $e),
            $e instanceof ProcdException => new HttpException(502, $e->userMessage(), previous: $e),
            default => $e,
        };
        if (!$e instanceof HttpException) {
            if (config('app.debug') && !request()->wantsJson()) {
                $whoops = new Run();
                $whoops->pushHandler(new PrettyPageHandler());
                $whoops->allowQuit(false);
                $whoops->writeToOutput(true);
                http_response_code(500);
                $whoops->handleException($e);
                return;
            }
            error_log((string) $e);
        }

        $status = $e instanceof HttpException ? $e->status : 500;
        $message = $e instanceof HttpException ? $e->getMessage() : 'Unerwarteter Fehler';

        $response = response()->status($status);
        foreach ($e instanceof HttpException ? $e->headers : [] as $name => $value) {
            $response->header($name, $value);
        }

        try {
            if (request()->wantsJson()) {
                $response->json(['error' => $message], $status);
            } else {
                $response->view('errors.error', ['status' => $status, 'message' => $message], $status);
            }
        } catch (\Throwable $renderError) {
            error_log((string) $renderError);
            $response->html('<h1>' . $status . '</h1><p>' . e($message) . '</p>', $status);
        }

        $response->send();
    }
}
