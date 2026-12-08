<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
| The private application lives next to this folder:
|   ~/domains/saratheedenim.com/inventory
|   ~/domains/saratheedenim.com/public_html
| Set INVENTORY_APP_BASE in hPanel PHP environment variables if the
| application folder cannot be that sibling.
*/
$appBase = getenv('INVENTORY_APP_BASE') ?: dirname(__DIR__).DIRECTORY_SEPARATOR.'inventory';

if (file_exists($maintenance = $appBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appBase.'/vendor/autoload.php';

putenv('APP_PUBLIC_PATH='.__DIR__);
$_ENV['APP_PUBLIC_PATH'] = __DIR__;
$_SERVER['APP_PUBLIC_PATH'] = __DIR__;

/** @var Application $app */
$app = require_once $appBase.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
