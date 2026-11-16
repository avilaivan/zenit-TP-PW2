<?php
/**
 * ZENIT · Front controller.
 *
 * Todas las peticiones pasan por acá (ver .htaccess).
 * 1. Configura la sesión de forma segura.
 * 2. Arma el contenedor de dependencias (Configuration).
 * 3. Cierra la sesión si la cuenta ya no existe o cambió su contraseña.
 * 4. Le pide al Router que ejecute controller/método.
 */

use app\Configuration;

date_default_timezone_set('America/Argentina/Buenos_Aires'); // fechas de partidas, códigos y panel

session_set_cookie_params([
    'httponly' => true,   // JS no puede leer la cookie de sesión
    'samesite' => 'Lax',  // protege los POST contra CSRF básico
]);
session_start();

require_once __DIR__ . '/app/Configuration.php';

$configuration = new Configuration();
$configuration->validarSesion();
$router = $configuration->getRouter();

$router->dispatch(
    Request::get('controller', 'home'),
    Request::get('method', 'show')
);
