<?php

use App\Config\ConfigManager;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

Dotenv::createImmutable(PROJECT_ROOT)->safeLoad();

ConfigManager::instance()->load(root('config'));

// php.ini rarely knows the time zone: TZ (Docker) or the system's own.
$zone = getenv('TZ') ?: preg_replace('#^.*/zoneinfo/#', '', (string) @readlink('/etc/localtime'));
if (in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
    date_default_timezone_set($zone);
}
