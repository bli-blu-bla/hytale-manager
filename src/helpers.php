<?php

define('PROJECT_ROOT', dirname(__DIR__));

function root(string ...$path): string
{
    return implode('/', [PROJECT_ROOT, ...$path]);
}

/** Pulls a service out of the DI container: service(Server::class). */
function service(string $id): mixed
{
    return \App\Container::get($id);
}

/** Reads a config value in dot notation: config('app.name'). */
function config(string $key, mixed $default = null): mixed
{
    return \App\Config\ConfigManager::instance()->get($key, $default);
}

function view(): \App\View\View
{
    return service(\App\View\View::class);
}

function request(): \App\Http\Request
{
    return service(\App\Http\Request::class);
}

function response(): \App\Http\Response
{
    return service(\App\Http\Response::class);
}

function session(): \App\Session\Session
{
    return service(\App\Session\Session::class);
}

function flash(): \App\Session\FlashMessage
{
    return service(\App\Session\FlashMessage::class);
}

function error(): \App\Helper\ErrorArray
{
    return service(\App\Helper\ErrorArray::class);
}

function password(): \App\Auth\Password
{
    return service(\App\Auth\Password::class);
}

function csrf_token(): string
{
    return session()->token();
}

function csrf_field(): \Illuminate\Support\HtmlString
{
    return new \Illuminate\Support\HtmlString('<input type="hidden" name="_token" value="' . e(csrf_token()) . '">');
}

/** Is the current page at (or below) $path? Marks the active navigation entry. */
function is_active(string $path): bool
{
    $current = rtrim(request()->path(), '/') ?: '/';
    return $current === $path || ($path !== '/' && str_starts_with($current, $path . '/'));
}
