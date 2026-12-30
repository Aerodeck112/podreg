<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Varianta cPanel „public_html”: aplicația stă în afara rădăcinii web, iar calea ei este în podreg-path.php
// (fișier creat de proprietar lângă acest index.php; vezi docs/INSTALARE-CPANEL.md). Implicit: directorul părinte.
$podregBase = is_file(__DIR__.'/podreg-path.php') ? rtrim((string) require __DIR__.'/podreg-path.php', '/') : dirname(__DIR__);

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $podregBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $podregBase.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $podregBase.'/bootstrap/app.php';

if ($podregBase !== dirname(__DIR__)) {
    $app->usePublicPath(__DIR__);
}

$app->handleRequest(Request::capture());
