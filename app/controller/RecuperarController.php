<?php

namespace app\controller;

use app\model\UsuarioModel;
use app\service\CorreoService;
use app\service\ValidadorRegistro;
use app\service\VerificacionService;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * "¿Olvidaste tu contraseña?"
 *
 *  GET  /recuperar            → pide el email
 *  POST /recuperar/enviar     → si el email existe, manda un código de 6 dígitos
 *  GET  /recuperar/codigo     → código + contraseña nueva (×2)
 *  POST /recuperar/cambiar    → valida el código y guarda la contraseña nueva
 *  POST /recuperar/reenviar   → código nuevo (con espera entre envíos)
 */
class RecuperarController
{
    private const ESPERA_REENVIO = 45; // segundos entre envíos

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private VerificacionService $verificacion,
        private CorreoService $correo
    ) {
    }

    public function show(): void
    {
        if (Session::estaLogueado()) {
            Redirect::to('');
        }
        $this->render->renderiza('recuperar', ['pantalla_auth' => true, 'email' => (string) Request::get('email', '')]);
    }

    public function enviar(): void
    {
        if (!Request::esPost()) {
            Redirect::to('recuperar');
        }
        $email = strtolower(Request::texto('email'));
        $usuario = filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->usuarios->buscarPorEmail($email) : null;

        if ($usuario === null) {
            $this->render->renderiza('recuperar', [
                'pantalla_auth' => true,
                'email' => $email,
                'error' => filter_var($email, FILTER_VALIDATE_EMAIL)
                    ? 'No hay ninguna cuenta registrada con ese email.'
                    : 'Ingresá un email válido.',
            ]);
            return;
        }

        // Mismo usuario pidiendo de nuevo muy rápido: no se manda otro mail, se sigue con el código anterior.
        if ((int) Session::get('recuperar_id') === (int) $usuario['id'] && $this->segundosDeEspera() > 0) {
            Redirect::to('recuperar/codigo');
        }
        $this->mandarCodigo($usuario);
        Redirect::to('recuperar/codigo');
    }

    public function codigo(): void
    {
        $usuario = $this->usuarioEnProceso();
        $this->render->renderiza('recuperarCodigo', [
            'pantalla_auth' => true,
            'email_oculto' => VerificacionService::ocultarEmail($usuario['email']),
            'minutos' => VerificacionService::VIGENCIA_MINUTOS,
        ]);
    }

    public function cambiar(): void
    {
        if (!Request::esPost()) {
            Redirect::to('recuperar/codigo');
        }
        $usuario = $this->usuarioEnProceso();
        $nueva = (string) Request::post('password', '');

        // Primero la contraseña: si está mal, el código NO se gasta.
        $error = ValidadorRegistro::validarPassword($nueva, (string) Request::post('confirmar_password', ''));
        if ($error !== null) {
            Session::flash('error', $error);
            Redirect::to('recuperar/codigo');
        }

        $codigo = preg_replace('/\D/', '', Request::texto('codigo'));
        $resultado = $this->verificacion->verificar($usuario, $codigo, VerificacionService::RECUPERAR);
        if ($resultado !== VerificacionService::OK) {
            Session::flash('error', VerificacionService::MENSAJES[$resultado]);
            Redirect::to('recuperar/codigo');
        }

        $this->usuarios->actualizarPasswordHash((int) $usuario['id'], password_hash($nueva, PASSWORD_DEFAULT));
        // El código llegó a su mail: eso también prueba que el email es suyo.
        $this->usuarios->activar((int) $usuario['id']);
        $this->usuarios->limpiarLoginFallidos((int) $usuario['id']); // si estaba bloqueado por intentos, se libera
        $this->correo->passwordCambiada($usuario);

        Session::borrar('recuperar_id');
        Session::borrar('recuperar_envio');
        Session::flash('ok', 'Listo, tu contraseña fue cambiada. Ya podés iniciar sesión.');
        Redirect::to('login');
    }

    public function reenviar(): void
    {
        if (!Request::esPost()) {
            Redirect::to('recuperar/codigo');
        }
        $usuario = $this->usuarioEnProceso();
        $espera = $this->segundosDeEspera();
        if ($espera > 0) {
            Session::flash('error', "Esperá $espera segundos para pedir otro código.");
        } elseif ($this->mandarCodigo($usuario)) {
            Session::flash('ok', 'Te mandamos un código nuevo.');
        }
        Redirect::to('recuperar/codigo');
    }

    // ── Privados ──────────────────────────────────────

    private function mandarCodigo(array $usuario): bool
    {
        Session::set('recuperar_id', (int) $usuario['id']);
        Session::set('recuperar_envio', time());
        $enviado = $this->verificacion->enviar($usuario, VerificacionService::RECUPERAR);
        if (!$enviado) {
            Session::flash('error', 'No pudimos enviar el mail. Probá "Reenviar código" en unos minutos.');
        }
        return $enviado;
    }

    private function segundosDeEspera(): int
    {
        return max(0, self::ESPERA_REENVIO - (time() - (int) Session::get('recuperar_envio', 0)));
    }

    private function usuarioEnProceso(): array
    {
        $id = Session::get('recuperar_id');
        $usuario = $id ? $this->usuarios->buscarPorId((int) $id) : null;
        if ($usuario === null) {
            Session::borrar('recuperar_id');
            Session::flash('info', 'Ingresá tu email para recuperar la contraseña.');
            Redirect::to('recuperar');
        }
        return $usuario;
    }
}
