<?php

use App\Exceptions\Handler;
use App\Exceptions\NotFoundHttpException;
use App\Http\Controller;

require __DIR__ . '/../src/bootstrap.php';

Handler::register();
session()->start();

$segments = array_values(array_filter(explode('/', request()->path()), fn($s) => $s !== ''));
$page = array_shift($segments) ?? 'index';
$class = 'Pages\\' . $page;

if (!preg_match('/^[a-z_]+$/', $page) || !class_exists($class) || !is_subclass_of($class, Controller::class)) {
    throw new NotFoundHttpException();
}

service($class)->handle(implode('/', $segments));
