<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// NOTA SOBRE RUTAS SEGÚN EL ENTORNO:
//
// ENTORNO LOCAL / NGROK (estructura Laravel clásica)
// └── laravel-bootstrap/
//     ├── app/
//     ├── bootstrap/
//     ├── public/          <- este archivo está aquí
//     ├── vendor/
//     └── artisan
// En este caso se usan rutas relativas a un nivel superior: __DIR__.'/../...'
//
// ENTORNO CPANEL (estructura separada recomendada)
// /home2/bodarocioyanthon/
// ├── laravel-bootstrap/   <- proyecto fuera de public_html
// │   ├── app/
// │   ├── bootstrap/
// │   ├── vendor/
// │   └── .env
// └── public_html/
//     └── index.php        <- este archivo (copiado o movido)
// En ese caso edita este archivo para usar:
//   __DIR__.'/../laravel-bootstrap/storage/framework/maintenance.php'
//   __DIR__.'/../laravel-bootstrap/vendor/autoload.php'
//   __DIR__.'/../laravel-bootstrap/bootstrap/app.php'
//
// SUBDOMINIO ANIDADO (ej: public_html/sipcaller-bitrix24)
// En ese caso usa "../../laravel-bootstrap/..." en lugar de "../laravel-bootstrap/..."

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
