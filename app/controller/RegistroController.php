<?php

namespace app\controller;

use app\model\UsuarioModel;
use app\service\FotoPerfilService;
use app\service\ValidadorRegistro;
use app\service\VerificacionService;
use InvalidArgumentException;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * Registro de cuenta + verificación por código enviado al mail.
 *
 * Campos: nombre completo, usuario, email, contraseña (×2), año de nacimiento, sexo, país y ciudad (mapa).
 * La foto de perfil se carga después, desde el perfil.
 *
 *  /registro            → formulario
 *  /registro/registrar  → crea la cuenta inactiva y manda el código
 *  /registro/verificar  → pantalla para ingresar el código
 *  /registro/confirmar  → valida el código y activa la cuenta
 *  /registro/reenviar   → manda un código nuevo
 */
class RegistroController
{
    private const ESPERA_REENVIO = 45; // segundos entre reenvíos

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private ValidadorRegistro $validador,
        private VerificacionService $verificacion,
        private FotoPerfilService $fotos
    ) {
    }

    public function show(): void
    {
        if (Session::estaLogueado()) {
            Redirect::to('');
        }
        // "form" no puede ir vacío: en Mustache un array vacío oculta la sección.
        $this->render->renderiza('registro', ['pantalla_auth' => true, 'form' => ['nuevo' => true]]);
    }

    public function registrar(): void
    {
        if (!Request::esPost()) {
            Redirect::to('registro');
        }
        $datos = $this->leerFormulario();

        $error = $this->validador->validar($datos);
        if ($error !== null) {
            $this->mostrarFormularioConError($error, $datos);
            return;
        }

        // Foto de perfil (opcional): se valida y se guarda ANTES de crear la cuenta
        $foto = null;
        $archivo = Request::archivo('foto_perfil');
        if ($archivo !== null && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $foto = $this->fotos->guardar($archivo);
            } catch (InvalidArgumentException $e) {
                $this->mostrarFormularioConError($e->getMessage(), $datos);
                return;
            }
        }

        $id = $this->usuarios->crear($datos);
        if ($foto !== null) {
            $this->usuarios->actualizarFoto($id, $foto);
        }
        $this->enviarCodigo($this->usuarios->buscarPorId($id));
        Redirect::to('registro/verificar');
    }

    /**
     * Link de activación del mail: /registro/activar?u=ID&c=CÓDIGO.
     * Hasta que la cuenta no se valida (por link o código) no se puede iniciar sesión.
     */
    public function activar(): void
    {
        $usuario = $this->usuarios->buscarPorId((int) Request::get('u', 0));
        if ($usuario === null) {
            Session::flash('error', 'El link de activación no es válido.');
            Redirect::to('login');
        }
        if ((int) $usuario['activo'] === 1) {
            Session::flash('info', 'Tu cuenta ya estaba activada. Iniciá sesión.');
            Redirect::to('login');
        }
        $codigo = preg_replace('/\D/', '', (string) Request::get('c', ''));
        $resultado = $this->verificacion->verificar($usuario, $codigo, VerificacionService::REGISTRO);
        if ($resultado !== VerificacionService::OK) {
            Session::set('verificar_id', (int) $usuario['id']);
            Session::flash('error', VerificacionService::MENSAJES[$resultado] . ' Pedí un código nuevo.');
            Redirect::to('registro/verificar');
        }

        $this->usuarios->activar((int) $usuario['id']);
        Session::borrar('verificar_id');
        Session::iniciar($usuario);
        Session::flash('ok', '¡Cuenta activada! Bienvenido a ZENIT, ' . $usuario['nombre_usuario'] . '.');
        Redirect::to('');
    }

    public function verificar(): void
    {
        $usuario = $this->usuarioPendiente();
        $this->render->renderiza('verificar', [
            'pantalla_auth' => true,
            'email_oculto' => VerificacionService::ocultarEmail($usuario['email']),
            'minutos' => VerificacionService::VIGENCIA_MINUTOS,
        ]);
    }

    public function confirmar(): void
    {
        if (!Request::esPost()) {
            Redirect::to('registro/verificar');
        }
        $usuario = $this->usuarioPendiente();
        $codigo = preg_replace('/\D/', '', Request::texto('codigo'));
        $resultado = $this->verificacion->verificar($usuario, $codigo, VerificacionService::REGISTRO);

        if ($resultado !== VerificacionService::OK) {
            Session::flash('error', VerificacionService::MENSAJES[$resultado]);
            Redirect::to('registro/verificar');
        }

        $this->usuarios->activar((int) $usuario['id']);
        Session::borrar('verificar_id');
        Session::iniciar($usuario);
        Session::flash('ok', '¡Cuenta verificada! Bienvenido a ZENIT, ' . $usuario['nombre_usuario'] . '.');
        Redirect::to(Session::tomarDestino());
    }

    public function reenviar(): void
    {
        if (!Request::esPost()) {
            Redirect::to('registro/verificar');
        }
        $usuario = $this->usuarioPendiente();
        $espera = self::ESPERA_REENVIO - (time() - (int) Session::get('ultimo_envio', 0));

        if ($espera > 0) {
            Session::flash('error', "Esperá $espera segundos para pedir otro código.");
        } elseif ($this->enviarCodigo($usuario)) {
            Session::flash('ok', 'Te mandamos un código nuevo.');
        }
        Redirect::to('registro/verificar');
    }

    // ── Privados ──────────────────────────────────────

    private function leerFormulario(): array
    {
        $latitud = Request::texto('latitud');
        $longitud = Request::texto('longitud');
        return [
            'nombre_completo' => preg_replace('/\s+/u', ' ', Request::texto('nombre_completo')),
            'nombre_usuario' => Request::texto('nombre_usuario'),
            'email' => strtolower(Request::texto('email')),
            'password' => (string) Request::post('password', ''),
            'confirmar_password' => (string) Request::post('confirmar_password', ''),
            'anio_nacimiento' => Request::texto('anio_nacimiento'),
            'sexo' => Request::texto('sexo'),
            'pais' => Request::texto('pais'),
            'ciudad' => Request::texto('ciudad'),
            'latitud' => $latitud !== '' ? $latitud : null,
            'longitud' => $longitud !== '' ? $longitud : null,
        ];
    }

    /** Manda el código y deja al usuario "pendiente de verificar" en la sesión. */
    private function enviarCodigo(array $usuario): bool
    {
        Session::set('verificar_id', (int) $usuario['id']);
        Session::set('ultimo_envio', time());

        $enviado = $this->verificacion->enviar($usuario, VerificacionService::REGISTRO);
        if (!$enviado) {
            Session::flash('error', 'No pudimos enviar el mail. Probá "Reenviar código" en unos minutos.');
        }
        return $enviado;
    }

    /** Usuario que está en proceso de verificación (o vuelve al login). */
    private function usuarioPendiente(): array
    {
        $id = Session::get('verificar_id');
        $usuario = $id ? $this->usuarios->buscarPorId((int) $id) : null;

        if ($usuario === null || (int) $usuario['activo'] === 1) {
            Session::borrar('verificar_id');
            Redirect::to('login');
        }
        return $usuario;
    }

    private function mostrarFormularioConError(string $error, array $datos): void
    {
        unset($datos['password'], $datos['confirmar_password']); // nunca se devuelven
        $datos['sexo_' . $datos['sexo']] = true;                  // para re-seleccionar el <select>
        $this->render->renderiza('registro', ['pantalla_auth' => true, 'error' => $error, 'form' => $datos]);
    }
}
