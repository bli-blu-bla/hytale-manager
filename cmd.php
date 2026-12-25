<?php

use App\Commands\IdleCommand;
use App\Commands\JobCommand;
use App\Commands\PasswordCommand;
use Symfony\Component\Console\Application;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/src/bootstrap.php';

$application = new Application(config('app.name'));
$application->addCommand(new PasswordCommand());
$application->addCommand(new JobCommand());
$application->addCommand(new IdleCommand());
$application->run();
