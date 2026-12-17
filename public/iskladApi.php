<?php
require __DIR__ . '/../vendor/autoload.php';

// Errors are logged, never shown to visitors (they reveal server paths and stack traces). For local debugging set
// displayErrors=true in env.ini, the middleware then turns the display on.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

use Isklad\MyorderCartWidgetMiddleware\IskladApp;
use Isklad\MyorderCartWidgetMiddleware\IskladEnv;

$app = new IskladApp(
    IskladEnv::fromIniFile(__DIR__ . '/../env.ini')
);

$app->iskladController();
