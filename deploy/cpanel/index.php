<?php

// Alternatif untuk document root tetap /home/akun/public_html.
// Salin hanya file ini dan isi web/public ke public_html, aplikasi ada di /home/akun/cbt/web.
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));
$private = dirname(__DIR__).'/cbt/web';

if (!is_file($private.'/vendor/autoload.php') || !is_file($private.'/bootstrap/app.php')) {
    http_response_code(503);
    exit('Instalasi belum tersedia.');
}
if (is_file($maintenance = $private.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $private.'/vendor/autoload.php';
$app = require $private.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
