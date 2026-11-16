<?php

namespace app\controller;

use app\model\UsuarioModel;
use app\service\VerificacionService;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * Inicio y cierre de sesión.
 */
class LoginController
{
    private const MAX_INTENTOS = 5;      // contraseñas mal seguidas…
    private const MINUTOS_BLOQUEO = 10;  // …y la cuenta queda bloqueada estos minutos

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private VerificacionService $verificacion
    ) {
    }

    public function show(): void
    {
        if (Session::estaLogueado()) {
            Redirect::to('');
        }
        $this->render->renderiza('login', ['pantalla_auth' => true]);
    }

    public function login(): void
    {
        if (!Request::esPost()) {
            Redirect::to('login');
        }
        $usuarioOEmail = Request::texto('usuario');
        $password = (string) Request::post('password', '');
        $usuario = $usuarioOEmail !== '' ? $this->usuarios->buscarParaLogin($usuarioOEmail) : null;

        // Fuerza bruta: después de MAX_INTENTOS contraseñas mal, la cuenta queda bloqueada unos minutos.
        $bloqueo = $usuario && !empty($usuario['login_bloqueado_hasta']) ? strtotime($usuario['login_bloqueado_hasta']) - time() : 0;
        if ($bloqueo > 0) {
            $this->error($usuarioOEmail, 'Demasiados intentos fallidos. Probá de nuevo en ' . (int) ceil($bloqueo / 60) . ' minuto(s) o recuperá tu contraseña.');
            return;
        }

        if ($usuario === null || !password_verify($password, $usuario['password'])) {
            if ($usuario !== null) {
                $this->usuarios->registrarLoginFallido((int) $usuario['id'], self::MAX_INTENTOS, self::MINUTOS_BLOQUEO);
            }
            $this->error($usuarioOEmail, 'Usuario o contraseña incorrectos.');
            return;
        }
        $this->usuarios->limpiarLoginFallidos((int) $usuario['id']);

        // Cuenta baneada: no entra. Ve la pantalla de cuenta suspendida.
        if ((int) ($usuario['baneado'] ?? 0) === 1) {
            Session::suspender($usuario);
            Redirect::to('suspendida');
        }

        // Cuenta sin verificar: le mandamos un código nuevo y lo llevamos a validarlo.
        // (si recién se mandó uno, no se manda otro: se evita llenar la casilla de mails)
        if (!(int) $usuario['activo']) {
            $reciente = (int) Session::get('verificar_id') === (int) $usuario['id']
                && time() - (int) Session::get('ultimo_envio', 0) < 45;
            Session::set('verificar_id', (int) $usuario['id']);
            if ($reciente) {
                Session::flash('info', 'Tu cuenta todavía no está verificada. Ingresá el código que te mandamos al mail.');
                Redirect::to('registro/verificar');
            }
            Session::set('ultimo_envio', time());
            $enviado = $this->verificacion->enviar($usuario, VerificacionService::REGISTRO);
            Session::flash(
                $enviado ? 'info' : 'error',
                $enviado ? 'Tu cuenta todavía no está verificada. Te mandamos un código nuevo al mail.'
                         : 'Tu cuenta no está verificada y no pudimos enviar el mail. Probá reenviar el código.'
            );
            Redirect::to('registro/verificar');
        }

        Session::iniciar($usuario);
        Redirect::to(Session::tomarDestino()); // ej: tocó JUGAR sin cuenta → vuelve al juego
    }

    private function error(string $usuario, string $mensaje): void
    {
        $this->render->renderiza('login', ['pantalla_auth' => true, 'error' => $mensaje, 'usuario' => $usuario]);
    }

    public function logout(): void
    {
        Session::cerrar();
        Redirect::to(''); // vuelve al lobby público
    }
}
