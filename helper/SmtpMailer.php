<?php
/**
 * Cliente SMTP mínimo, sin librerías externas.
 *
 * Funciona con Gmail (smtp.gmail.com, puerto 587 + TLS) usando una
 * "contraseña de aplicación". Requiere la extensión openssl de PHP
 * (viene activada en XAMPP).
 *
 * Conversación SMTP:
 *   EHLO → STARTTLS → EHLO → AUTH LOGIN → MAIL FROM → RCPT TO → DATA → QUIT
 *
 * Las imágenes (el logo) viajan dentro del mail como partes "inline"
 * (multipart/related), así se ven aunque el sitio esté en localhost.
 */
class SmtpMailer implements MailerInterface
{
    private const TIMEOUT = 20;

    /** @var resource|null */
    private $socket = null;

    /** Último error (para mostrarlo en el script de prueba). */
    public string $ultimoError = '';

    public function __construct(
        private string $host,
        private int $puerto,
        private string $usuario,
        private string $clave,
        private string $remitente,
        private string $nombreRemitente,
        private string $seguridad = 'tls',   // "tls" (587) o "ssl" (465)
        private bool $verificarCertificado = true
    ) {
    }

    public function enviar(string $para, string $asunto, string $html, array $imagenes = []): bool
    {
        try {
            $this->conectar();
            $this->autenticar();
            $this->comando("MAIL FROM:<{$this->remitenteReal()}>", [250]);
            $this->comando("RCPT TO:<{$para}>", [250, 251]);
            $this->comando('DATA', [354]);
            $this->comando($this->armarMensaje($para, $asunto, $html, $imagenes) . "\r\n.", [250]);
            $this->comando('QUIT', [221]);
            return true;
        } catch (RuntimeException $e) {
            $this->ultimoError = $e->getMessage();
            Log::error('SMTP: ' . $e->getMessage());
            return false;
        } finally {
            if (is_resource($this->socket)) {
                fclose($this->socket);
            }
            $this->socket = null;
        }
    }

    // ── Conexión ──────────────────────────────────────

    private function conectar(): void
    {
        $contexto = stream_context_create(['ssl' => [
            'verify_peer' => $this->verificarCertificado,
            'verify_peer_name' => $this->verificarCertificado,
            'allow_self_signed' => !$this->verificarCertificado,
        ]]);
        $protocolo = $this->seguridad === 'ssl' ? 'ssl://' : 'tcp://';

        $this->socket = @stream_socket_client(
            $protocolo . $this->host . ':' . $this->puerto,
            $codigoError,
            $mensajeError,
            self::TIMEOUT,
            STREAM_CLIENT_CONNECT,
            $contexto
        );
        if (!$this->socket) {
            throw new RuntimeException("No se pudo conectar a {$this->host}:{$this->puerto} ($mensajeError)");
        }
        stream_set_timeout($this->socket, self::TIMEOUT);

        $this->leerRespuesta([220]);
        $this->comando('EHLO ' . $this->nombreEquipo(), [250]);

        if ($this->seguridad === 'tls') {
            $this->comando('STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo iniciar TLS (¿certificados de PHP? ver README → Mails).');
            }
            $this->comando('EHLO ' . $this->nombreEquipo(), [250]);
        }
    }

    /** Nombre con el que el servidor se presenta (EHLO): el dominio real del sitio si existe. */
    private function nombreEquipo(): string
    {
        $host = preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? gethostname() ?: 'localhost'));
        return $host !== '' ? $host : 'localhost';
    }

    private function autenticar(): void
    {
        $this->comando('AUTH LOGIN', [334]);
        $this->comando(base64_encode($this->usuario), [334]);
        $this->comando(base64_encode($this->clave), [235]);
    }

    // ── Armado del mensaje (MIME) ─────────────────────
    //
    // Para que Gmail/Outlook lo dejen en la bandeja de entrada (y no en spam):
    //  - versión en TEXTO PLANO además del HTML (un mail solo-HTML suma puntos de spam)
    //  - Message-ID con el dominio del remitente (no uno inventado como "zenit.local")
    //  - From = la misma cuenta que se autentica (si no, Gmail lo reescribe y queda sospechoso)
    //
    //  multipart/related
    //   ├─ multipart/alternative
    //   │   ├─ text/plain
    //   │   └─ text/html
    //   └─ image/png (logo, cid:logo)

    private function armarMensaje(string $para, string $asunto, string $html, array $imagenes): string
    {
        $relacionado = 'zenit_rel_' . bin2hex(random_bytes(8));
        $alternativo = 'zenit_alt_' . bin2hex(random_bytes(8));
        $remitente = $this->remitenteReal();
        $dominio = substr(strrchr($remitente, '@') ?: '@localhost', 1);

        $cabeceras = [
            'Date: ' . date('r'),
            'From: ' . $this->codificar($this->nombreRemitente) . " <{$remitente}>",
            'Reply-To: ' . $this->codificar($this->nombreRemitente) . " <{$remitente}>",
            "To: <{$para}>",
            'Subject: ' . $this->codificar($asunto),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '.' . time() . "@{$dominio}>",
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated', // mail automático de la app (código, aviso)
            "Content-Type: multipart/related; boundary=\"$relacionado\"",
        ];

        $alternativa = "Content-Type: multipart/alternative; boundary=\"$alternativo\"\r\n\r\n"
            . "--$alternativo\r\n" . $this->parte('text/plain; charset=UTF-8', self::textoPlano($html)) . "\r\n"
            . "--$alternativo\r\n" . $this->parte('text/html; charset=UTF-8', $html) . "\r\n"
            . "--$alternativo--";

        $partes = [$alternativa];
        foreach ($imagenes as $cid => $ruta) {
            if (is_file($ruta)) {
                $tipo = mime_content_type($ruta) ?: 'image/png';
                $partes[] = $this->parte($tipo, file_get_contents($ruta), [
                    "Content-ID: <$cid>",
                    'Content-Disposition: inline; filename="' . basename($ruta) . '"',
                ]);
            }
        }

        $cuerpo = '';
        foreach ($partes as $parte) {
            $cuerpo .= "--$relacionado\r\n$parte\r\n";
        }
        return implode("\r\n", $cabeceras) . "\r\n\r\n" . $cuerpo . "--$relacionado--";
    }

    /**
     * Con Gmail el remitente tiene que ser la misma cuenta con la que se inicia sesión.
     * Si en config.ini pusieron otro mail en "mail_remitente", se usa el usuario SMTP.
     */
    private function remitenteReal(): string
    {
        $esGmail = str_contains(strtolower($this->host), 'gmail');
        if ($esGmail && filter_var($this->usuario, FILTER_VALIDATE_EMAIL)
            && strcasecmp($this->usuario, $this->remitente) !== 0) {
            return $this->usuario;
        }
        return $this->remitente;
    }

    /** Versión en texto plano del HTML (para la parte text/plain). */
    private static function textoPlano(string $html): string
    {
        $texto = preg_replace('#<(br|/p|/h1|/tr|/div)[^>]*>#i', "\n", $html);
        $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace("/[ \t]+/", ' ', $texto);
        $texto = preg_replace("/\n\s*\n+/", "\n\n", $texto);
        return trim(implode("\n", array_map('trim', explode("\n", $texto))));
    }

    /** Una parte MIME en base64 (líneas de 76 caracteres). */
    private function parte(string $tipo, string $contenido, array $extras = []): string
    {
        $cabeceras = array_merge(["Content-Type: $tipo", 'Content-Transfer-Encoding: base64'], $extras);
        return implode("\r\n", $cabeceras) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($contenido)));
    }

    /** Texto con acentos en cabeceras (=?UTF-8?B?...?=). */
    private function codificar(string $texto): string
    {
        return '=?UTF-8?B?' . base64_encode($texto) . '?=';
    }

    // ── Lectura / escritura del socket ────────────────

    /** Envía una línea y verifica que el servidor responda con un código esperado. */
    private function comando(string $linea, array $codigosOk): string
    {
        fwrite($this->socket, $linea . "\r\n");
        return $this->leerRespuesta($codigosOk);
    }

    private function leerRespuesta(array $codigosOk): string
    {
        $respuesta = '';
        // Las respuestas multilínea tienen "250-..." y la última "250 ..."
        while (($linea = fgets($this->socket, 515)) !== false) {
            $respuesta .= $linea;
            if (isset($linea[3]) && $linea[3] === ' ') {
                break;
            }
        }
        $codigo = (int) substr($respuesta, 0, 3);
        if (!in_array($codigo, $codigosOk, true)) {
            throw new RuntimeException('El servidor respondió: ' . trim($respuesta ?: 'sin respuesta'));
        }
        return $respuesta;
    }
}
