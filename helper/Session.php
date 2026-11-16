<?php
/**
 * Envoltorio de $_SESSION: usuario logueado y mensajes "flash"
 * (se muestran una sola vez después de un redirect).
 */
class Session
{
    // ── Usuario logueado ──────────────────────────────

    public static function iniciar(array $usuario): void
    {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = (int) $usuario['id'];
        $_SESSION['usuario_huella'] = self::huella($usuario);
        unset($_SESSION['suspension']);
    }

    /**
     * "Huella" de la cuenta: cambia si la cuenta se borra y se vuelve a crear, o si cambia la contraseña.
     * Si la huella guardada ya no coincide, la sesión es vieja y se cierra (ver validar()).
     */
    public static function huella(array $usuario): string
    {
        return hash('sha256', $usuario['id'] . '|' . $usuario['password'] . '|' . ($usuario['creado'] ?? ''));
    }

    /**
     * Cuenta baneada: se cierra la sesión y se recuerda el motivo para la pantalla /suspendida.
     */
    public static function suspender(array $usuario): void
    {
        unset($_SESSION['usuario_id'], $_SESSION['usuario_huella'], $_SESSION['zenit_partida']);
        session_regenerate_id(true);
        $_SESSION['suspension'] = [
            'usuario' => $usuario['nombre_usuario'],
            'motivo' => $usuario['baneo_motivo'] ?? null,
            'fecha' => !empty($usuario['baneado_el']) ? date('d/m/Y', strtotime($usuario['baneado_el'])) : null,
        ];
    }

    /** Después de cambiar la contraseña: esta sesión sigue, las demás quedan cerradas. */
    public static function actualizarHuella(array $usuario): void
    {
        $_SESSION['usuario_huella'] = self::huella($usuario);
    }

    /**
     * Cierra la sesión si la cuenta ya no existe, no está activa, o cambió (huella distinta).
     * @param array|null $usuario la cuenta de usuario_id (o null si no existe)
     */
    public static function validar(?array $usuario): void
    {
        if (self::usuarioId() === null) {
            return;
        }
        $valida = $usuario !== null && (int) $usuario['activo'] === 1 && (int) ($usuario['baneado'] ?? 0) === 0
            && hash_equals((string) ($_SESSION['usuario_huella'] ?? ''), self::huella($usuario));
        if (!$valida) {
            unset($_SESSION['usuario_id'], $_SESSION['usuario_huella'], $_SESSION['zenit_partida']);
        }
    }

    public static function usuarioId(): ?int
    {
        return isset($_SESSION['usuario_id']) ? (int) $_SESSION['usuario_id'] : null;
    }

    public static function estaLogueado(): bool
    {
        return self::usuarioId() !== null;
    }

    /**
     * Corta la ejecución y manda al login si no hay sesión.
     * Recuerda la página pedida para volver ahí después de entrar
     * (ej: tocó JUGAR sin cuenta → login → juego).
     */
    public static function requerirLogin(string $mensaje = 'Iniciá sesión o creá una cuenta para continuar.'): int
    {
        $id = self::usuarioId();
        if ($id === null && is_array(self::get('suspension'))) {
            Redirect::to('suspendida'); // cuenta baneada: no tiene sentido pedirle que inicie sesión
        }
        if ($id === null) {
            if (!Request::esPost()) { // un formulario a medias no se repite después del login
                self::set('volver', self::rutaActual());
            }
            self::flash('info', $mensaje);
            Redirect::to('login');
        }
        return $id;
    }

    /** Ruta a la que hay que volver después del login ('' = lobby). Se usa una sola vez. */
    public static function tomarDestino(): string
    {
        $destino = (string) self::get('volver', '');
        self::borrar('volver');
        return $destino;
    }

    /** Ruta pedida, relativa al proyecto (ej: "juego" o "perfil/ver?u=demo"). */
    private static function rutaActual(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $base = Url::base();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        return ltrim($uri, '/'); // Redirect::to siempre la antepone a la URL base: no se puede salir del sitio
    }

    public static function cerrar(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    // ── Protección CSRF de los formularios ────────────

    /** Token secreto de esta sesión (va en un <input type="hidden" name="csrf">). */
    public static function csrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['csrf'];
    }

    /** Corta si el formulario no vino por POST o sin el token correcto. */
    public static function exigirFormulario(string $volverA = ''): void
    {
        $token = (string) Request::post('csrf', '');
        if (!Request::esPost() || !hash_equals(self::csrf(), $token)) {
            self::flash('error', 'El formulario venció. Probá de nuevo.');
            Redirect::to($volverA);
        }
    }

    // ── Valores genéricos ─────────────────────────────

    public static function set(string $clave, $valor): void
    {
        $_SESSION[$clave] = $valor;
    }

    public static function get(string $clave, $porDefecto = null)
    {
        return $_SESSION[$clave] ?? $porDefecto;
    }

    public static function borrar(string $clave): void
    {
        unset($_SESSION[$clave]);
    }

    // ── Mensajes flash ────────────────────────────────

    /** @param string $tipo "ok" | "error" | "info" */
    public static function flash(string $tipo, string $mensaje): void
    {
        $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
    }

    public static function tomarFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }
}
