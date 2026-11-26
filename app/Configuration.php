<?php

namespace app;

use app\controller\HomeController;
use app\controller\JuegoController;
use app\controller\LoginController;
use app\controller\MantenimientoController;
use app\controller\AdminController;
use app\controller\EditorController;
use app\controller\PerfilController;
use app\controller\ProponerController;
use app\controller\RankingController;
use app\controller\RecuperarController;
use app\controller\RegistroController;
use app\controller\JugadoresController;
use app\controller\SuspendidaController;
use app\model\CategoriaModel;
use app\model\EstadisticaModel;
use app\model\MetricasModel;
use app\model\PartidaModel;
use app\model\PreguntaModel;
use app\model\PreguntaVistaModel;
use app\model\RankingModel;
use app\model\ReporteModel;
use app\model\RespuestaModel;
use app\model\SugerenciaModel;
use app\model\UsuarioModel;
use app\service\CorreoService;
use app\service\EstadoJuego;
use app\service\FotoPerfilService;
use app\service\JuegoService;
use app\service\MediaService;
use app\service\NivelService;
use app\service\PaisService;
use app\service\PerfilService;
use app\service\RankingService;
use app\service\ReporteService;
use app\service\RuletaService;
use app\service\ValidadorRegistro;
use app\service\VerificacionService;
use LogMailer;
use MailerInterface;
use MustacheRender;
use MyDatabase;
use Redirect;
use Request;
use Router;
use Session;
use SmtpMailer;
use Url;

require_once __DIR__ . '/../helper/Autoloader.php';

/**
 * Contenedor de dependencias: el ÚNICO lugar que sabe cómo se arma cada objeto.
 *
 * Los controllers y servicios reciben lo que necesitan por constructor
 * (inyección de dependencias), por eso son fáciles de leer y de cambiar.
 * El Router busca acá los métodos "get{Nombre}Controller()".
 */
class Configuration
{
    private array $config;
    private ?MyDatabase $database = null;
    private ?MediaService $media = null;
    private array|false|null $usuarioActual = false; // false = todavía no se buscó

    public function __construct()
    {
        $archivo = __DIR__ . '/../config/config.ini';
        if (!file_exists($archivo)) {
            exit('Falta config/config.ini. Copiá config/config.example.ini y completalo.');
        }
        $this->config = parse_ini_file($archivo);
    }

    public function getRouter(): Router
    {
        return new Router($this, 'home', 'show');
    }

    /**
     * Se llama en cada petición (index.php): si la cuenta de la sesión ya no existe,
     * no está verificada o cambió su contraseña, la sesión se cierra sola.
     */
    public function validarSesion(): void
    {
        $usuario = $this->usuarioActual();
        if ($usuario !== null && (int) ($usuario['baneado'] ?? 0) === 1) {
            // Lo banearon mientras estaba jugando: se le cierra la sesión y ve la pantalla de cuenta suspendida.
            Session::suspender($usuario);
            $this->usuarioActual = false;
            if (!Request::esPost()) {
                Redirect::to('suspendida');
            }
            return; // las llamadas del juego (POST) reciben "sesión expirada"
        }
        Session::validar($usuario);
        $this->usuarioActual = false; // si se cerró, que se vuelva a leer
    }

    /** La cuenta logueada (una sola consulta por petición). */
    private function usuarioActual(): ?array
    {
        if ($this->usuarioActual === false) {
            $id = Session::usuarioId();
            $this->usuarioActual = $id !== null ? $this->getUsuarioModel()->buscarPorId($id) : null;
        }
        return $this->usuarioActual;
    }

    // ════════════════════════════════════════════════
    //  Controllers (una URL /nombre → getNombreController)
    // ════════════════════════════════════════════════

    public function getHomeController(): HomeController
    {
        return new HomeController($this->getRender(), $this->getUsuarioModel(), $this->getPerfilService(),
            $this->getJuegoService(), $this->getRankingService());
    }

    public function getLoginController(): LoginController
    {
        return new LoginController($this->getRender(), $this->getUsuarioModel(), $this->getVerificacionService());
    }

    public function getRegistroController(): RegistroController
    {
        return new RegistroController($this->getRender(), $this->getUsuarioModel(),
            new ValidadorRegistro($this->getUsuarioModel(), new PaisService()), $this->getVerificacionService(),
            new FotoPerfilService());
    }

    public function getPerfilController(): PerfilController
    {
        return new PerfilController($this->getRender(), $this->getUsuarioModel(), $this->getPerfilService(),
            new FotoPerfilService(), $this->getVerificacionService(), $this->getCorreoService(), $this->getRankingService());
    }

    public function getJuegoController(): JuegoController
    {
        return new JuegoController($this->getRender(), $this->getJuegoService(), $this->getCategoriaModel(),
            new ReporteService(new EstadoJuego(), new ReporteModel($this->getDatabase())));
    }

    public function getRecuperarController(): RecuperarController
    {
        return new RecuperarController($this->getRender(), $this->getUsuarioModel(), $this->getVerificacionService(),
            $this->getCorreoService());
    }

    /** Buscador de perfiles por nombre de usuario. */
    public function getJugadoresController(): JugadoresController
    {
        return new JugadoresController($this->getRender(), $this->getUsuarioModel(), $this->getPerfilService());
    }

    /** Pantalla "cuenta suspendida" (baneo). */
    public function getSuspendidaController(): SuspendidaController
    {
        return new SuspendidaController($this->getRender());
    }

    public function getRankingController(): RankingController
    {
        return new RankingController($this->getRender(), $this->getRankingService(), $this->getUsuarioModel());
    }

    private function getRankingService(): RankingService
    {
        return new RankingService(new RankingModel($this->getDatabase()), $this->getPerfilService(), new PaisService());
    }

    /** "Crear pregunta": los jugadores proponen preguntas. */
    public function getProponerController(): ProponerController
    {
        return new ProponerController($this->getRender(), $this->getCategoriaModel(),
            new PreguntaModel($this->getDatabase()), new SugerenciaModel($this->getDatabase()));
    }

    /** Panel del editor: preguntas, categorías, reportes y propuestas (solo rol editor). */
    public function getEditorController(): EditorController
    {
        $db = $this->getDatabase();
        return new EditorController($this->getRender(), $this->getUsuarioModel(), $this->getCategoriaModel(),
            new PreguntaModel($db), new ReporteModel($db), new SugerenciaModel($db));
    }

    /** Panel del administrador: métricas y reportes (solo rol admin). */
    public function getAdminController(): AdminController
    {
        $db = $this->getDatabase();
        return new AdminController($this->getRender(), $this->getUsuarioModel(), new MetricasModel($db),
            new RespuestaModel($db), new PaisService());
    }

    // Sección que por ahora solo muestra "EN MANTENIMIENTO"
    public function getZenitplusController(): MantenimientoController
    {
        return new MantenimientoController($this->getRender(), 'ZENIT+', 'nav_zenitplus');
    }

    // ════════════════════════════════════════════════
    //  Servicios
    // ════════════════════════════════════════════════

    private function getJuegoService(): JuegoService
    {
        return new JuegoService(new EstadoJuego(), new RuletaService(), $this->getCategoriaModel(),
            new PreguntaModel($this->getDatabase()), $this->getEstadisticaModel(),
            new PartidaModel($this->getDatabase()), new PreguntaVistaModel($this->getDatabase()),
            new RespuestaModel($this->getDatabase()));
    }

    private function getPerfilService(): PerfilService
    {
        return new PerfilService($this->getEstadisticaModel(), new PartidaModel($this->getDatabase()),
            new NivelService(), $this->getMedia(), new PaisService());
    }

    private function getVerificacionService(): VerificacionService
    {
        return new VerificacionService($this->getUsuarioModel(), $this->getCorreoService());
    }

    private function getCorreoService(): CorreoService
    {
        return new CorreoService($this->getMailer(), $this->getMedia());
    }

    /** Lee la carpeta media/ (logo, favicon, íconos de categorías). */
    private function getMedia(): MediaService
    {
        return $this->media ??= new MediaService();
    }

    /** "smtp" envía mails de verdad (por defecto); "log" los escribe en log/correos.log (solo pruebas). */
    private function getMailer(): MailerInterface
    {
        if (($this->config['mail_modo'] ?? 'smtp') === 'log') {
            return new LogMailer();
        }
        return new SmtpMailer(
            $this->config['smtp_host'],
            (int) $this->config['smtp_puerto'],
            $this->config['smtp_usuario'],
            $this->config['smtp_clave'],
            $this->config['mail_remitente'],
            $this->config['mail_nombre'] ?? 'ZENIT',
            $this->config['smtp_seguridad'] ?? 'tls',
            (bool) ($this->config['smtp_verificar_ssl'] ?? true)
        );
    }

    // ════════════════════════════════════════════════
    //  Modelos, base de datos y vistas
    // ════════════════════════════════════════════════

    private function getUsuarioModel(): UsuarioModel
    {
        return new UsuarioModel($this->getDatabase());
    }

    private function getCategoriaModel(): CategoriaModel
    {
        return new CategoriaModel($this->getDatabase(), $this->getMedia());
    }

    private function getEstadisticaModel(): EstadisticaModel
    {
        return new EstadisticaModel($this->getDatabase());
    }

    /** Una sola conexión por petición. */
    private function getDatabase(): MyDatabase
    {
        return $this->database ??= new MyDatabase(
            $this->config['db_host'],
            $this->config['db_user'],
            $this->config['db_pass'],
            $this->config['db_name']
        );
    }

    /** Fecha del último cambio en public/css y public/js (sirve de número de versión). */
    private function versionArchivos(): int
    {
        $archivos = glob(dirname(__DIR__) . '/public/{css,js}/*.{css,js}', GLOB_BRACE) ?: [];
        return $archivos ? max(array_map('filemtime', $archivos)) : 0;
    }

    /** El layout recibe siempre la URL base, logo, usuario logueado y mensaje flash. */
    private function getRender(): MustacheRender
    {
        return new MustacheRender(function (): array {
            $usuario = Session::estaLogueado() ? $this->getUsuarioModel()->buscarPorId(Session::usuarioId()) : null;
            $rol = $usuario['rol'] ?? null;
            return [
                'base' => Url::base(),
                'v' => $this->versionArchivos(), // ?v= en CSS/JS: el navegador nunca usa una versión vieja
                // Fondo de la página: el lobby usa el de las categorías; el resto, el espacio vacío
                'fondo_home_url' => $this->getMedia()->fondo('home'),
                'fondo_espacio_url' => $this->getMedia()->fondo('espacio'),
                'logo' => $this->getMedia()->logo(),
                'favicon' => $this->getMedia()->favicon(),
                'apple_icon' => $this->getMedia()->appleTouchIcon(),
                // Emojis para el panel de marca del login/registro
                'categorias_marca' => $usuario ? [] : $this->getCategoriaModel()->todas(),
                'logueado' => $usuario !== null,
                'yo' => $usuario ? $this->getPerfilService()->resumen($usuario) : null,
                'es_admin' => $rol === 'admin',    // solo el admin ve "Admin" (métricas) en el menú
                'es_editor' => $rol === 'editor',  // solo el editor ve "Editor" (preguntas) en el menú
                'csrf' => Session::csrf(),    // token de los formularios del Editor y de "Crear pregunta"
                'flash' => Session::tomarFlash(),
                'anio' => date('Y'),
            ];
        });
    }
}
