<?php
/**
 * ZENIT · Front controller.
 *
 * Todas las peticiones pasan por acá (ver .htaccess).
 * 1. Configura la sesión de forma segura.
 * 2. Arma el contenedor de dependencias (Configuration).
 * 3. VALIDA AL USUARIO una sola vez: cierra la sesión si la cuenta ya no existe o cambió su contraseña.
 * 4. CONTROLA EL ACCESO una sola vez (sesión y rol, ver helper/Acceso.php).
 * 5. Le pide al Router que ejecute controller/método.
 * Los controllers ya no validan nada de esto: si su código corre, el usuario tiene permiso.
 */

use app\Configuration;

date_default_timezone_set('America/Argentina/Buenos_Aires'); // fechas de partidas, códigos y panel

$esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$esLocal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1'], true);

// En producción nunca se muestran errores de PHP en pantalla (revelan rutas y consultas): van al log.
if (!$esLocal) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// Cabeceras de seguridad
header('X-Frame-Options: SAMEORIGIN');             // nadie puede meter ZENIT en un iframe (clickjacking)
header('X-Content-Type-Options: nosniff');          // el navegador no "adivina" tipos de archivo
header('Referrer-Policy: strict-origin-when-cross-origin');

ini_set('session.use_strict_mode', '1');    // no acepta ids de sesión inventados (fijación de sesión)
ini_set('session.use_only_cookies', '1');   // el id de sesión nunca viaja en la URL
session_set_cookie_params([
    'httponly' => true,   // JS no puede leer la cookie de sesión
    'samesite' => 'Lax',  // protege los POST contra CSRF básico
    'secure' => $esHttps, // con HTTPS la cookie nunca viaja sin cifrar
]);
session_start();

require_once __DIR__ . '/app/Configuration.php';

$configuration = new Configuration();
$controller = (string) Request::get('controller', 'home');
$metodo = (string) Request::get('method', 'show');

$usuario = $configuration->usuarioLogueado();          // 3. ¿quién es? (null = visitante)
Acceso::verificar($controller, $metodo, $usuario);    // 4. ¿puede entrar acá? (login y rol)

$configuration->getRouter()->dispatch($controller, $metodo);
