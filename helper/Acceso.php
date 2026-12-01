<?php
/**
 * Control de acceso (RBAC) en UN SOLO LUGAR.
 *
 * index.php lo llama una vez por petición, ANTES de ejecutar cualquier controller.
 * Por eso los controllers ya no validan sesión ni rol: si su código corre,
 * el usuario ya tiene permiso.
 *
 *  - SOLO_ROL:        secciones de un rol (editor, admin). Sin sesión → login; otro rol → lobby.
 *  - SOLO_LOGUEADOS:  secciones para cualquier usuario con sesión. Sin sesión → login.
 *  - PUBLICAS:        excepciones "controller/método" que no piden sesión.
 *  - SOLO_INVITADOS:  login, registro y recuperar contraseña: con sesión ya abierta → lobby.
 *  - Todo lo demás (home, ranking, buscador de jugadores) es público.
 */
class Acceso
{
    private const SOLO_ROL = [
        'editor' => 'editor',   // /editor/...  → solo rol editor
        'admin' => 'admin',     // /admin/...   → solo rol admin
    ];

    private const SOLO_LOGUEADOS = ['juego', 'perfil', 'proponer'];

    private const PUBLICAS = ['perfil/ver']; // el perfil público se ve sin cuenta (QR, ranking)

    private const SOLO_INVITADOS = ['login', 'registro', 'recuperar'];
    private const SALIR = 'login/logout';     // cerrar sesión: obvio que se hace con sesión

    /**
     * @param array|null $usuario la cuenta logueada (ya validada por Configuration::usuarioLogueado) o null
     */
    public static function verificar(string $controller, string $metodo, ?array $usuario): void
    {
        $controller = strtolower($controller);
        $ruta = $controller . '/' . strtolower($metodo);

        if ($usuario !== null && in_array($controller, self::SOLO_INVITADOS, true) && $ruta !== self::SALIR) {
            Redirect::to(''); // ya tiene sesión: no tiene sentido loguearse o registrarse de nuevo
        }

        $rolPedido = self::SOLO_ROL[$controller] ?? null;
        $pideSesion = $rolPedido !== null
            || (in_array($controller, self::SOLO_LOGUEADOS, true) && !in_array($ruta, self::PUBLICAS, true));

        if (!$pideSesion) {
            return;
        }
        if ($usuario === null) {
            self::sinSesion();
        }
        if ($rolPedido !== null && $usuario['rol'] !== $rolPedido) {
            Session::flash('error', 'Esa sección es solo para el rol ' . $rolPedido . '.');
            Redirect::to('');
        }
    }

    /** Sin sesión: las llamadas fetch reciben 401 en JSON; las páginas van al login. */
    private static function sinSesion(): void
    {
        if (Request::esperaJson()) {
            Json::error('Tu sesión expiró. Volvé a iniciar sesión.', 401);
        }
        Session::requerirLogin();
    }
}
