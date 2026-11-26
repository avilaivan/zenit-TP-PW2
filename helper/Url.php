<?php
/**
 * Arma URLs teniendo en cuenta la carpeta donde está instalado el proyecto.
 *
 * En XAMPP:      http://localhost/ZENIT-TPW2/perfil  → base = "/ZENIT-TPW2"
 * En producción: https://zenit.example/perfil        → base = ""
 * Se calcula solo a partir de index.php, no hay que configurar nada.
 */
class Url
{
    public static function base(): string
    {
        $carpeta = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return rtrim($carpeta, '/');
    }

    /** Url::to('perfil/ver') → "/ZENIT-TPW2/perfil/ver" */
    public static function to(string $ruta = ''): string
    {
        return self::base() . '/' . ltrim($ruta, '/');
    }

    /** URL completa con dominio (la usan el QR del perfil y el link de activación del mail). */
    public static function absoluta(string $ruta = ''): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        // Solo caracteres válidos de un dominio (el encabezado Host lo manda el navegador)
        $host = preg_replace('/[^A-Za-z0-9.:\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
        return ($https ? 'https' : 'http') . '://' . $host . self::to($ruta);
    }
}
