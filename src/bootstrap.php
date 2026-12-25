<?php

use App\Config\ConfigManager;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

Dotenv::createImmutable(PROJECT_ROOT)->safeLoad();

ConfigManager::instance()->load(root('config'));
