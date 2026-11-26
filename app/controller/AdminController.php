<?php

namespace app\controller;

use app\model\MetricasModel;
use app\model\RespuestaModel;
use app\model\UsuarioModel;
use app\service\NivelService;
use app\service\PaisService;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * Panel del ADMINISTRADOR (rol "admin"): reportes y estadísticas. Nada más.
 * Un jugador, un editor o un visitante que pega estas URLs vuelve al inicio (RBAC).
 *
 *  GET /admin?periodo=dia|semana|mes|anio|todo   → indicadores, gráficos y tablas del período
 *  GET /admin/actividad?u=                       → últimas preguntas respondidas por los jugadores
 *
 * Todos los números y gráficos se filtran por el período elegido. Con "Imprimir"
 * sale una versión limpia (sin menú ni botones) con las tablas de datos.
 */
class AdminController
{
    public const PERIODOS = ['dia' => 'Hoy', 'semana' => 'Esta semana', 'mes' => 'Este mes', 'anio' => 'Este año', 'todo' => 'Todo'];
    private const SEXOS = ['masculino' => 'Masculino', 'femenino' => 'Femenino', 'no_informa' => 'Prefiere no decirlo'];
    private const EDADES = ['menores' => 'Menores (hasta 17)', 'medio' => 'Medio (18 a 64)', 'jubilados' => 'Jubilados (65 o más)'];

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private MetricasModel $metricas,
        private RespuestaModel $respuestas,
        private PaisService $paises
    ) {
    }

    public function show(): void
    {
        $this->admin();
        $periodo = isset(self::PERIODOS[Request::get('periodo')]) ? Request::get('periodo') : 'mes';
        [$desde, $hasta, $descripcion] = self::rangoDe($periodo);

        $ind = $this->metricas->indicadores($desde, $hasta);
        $ind['acierto'] = NivelService::porcentaje($ind['respuestas_correctas'], $ind['respuestas']);

        $usuarios = array_map(fn($f) => [
            'usuario' => $f['nombre_usuario'],
            'pais' => $f['pais'],
            'respondidas' => (int) $f['respondidas'],
            'correctas' => (int) $f['correctas'],
            'porcentaje' => NivelService::porcentaje((int) $f['correctas'], (int) $f['respondidas']),
        ], $this->metricas->aciertoPorUsuario($desde, $hasta));

        $paises = self::conPorcentaje($this->metricas->porPais($desde, $hasta));
        foreach ($paises as &$p) {
            $p['bandera'] = $this->paises->bandera($p['etiqueta']);
        }
        unset($p);
        $sexos = self::conPorcentaje(self::traducir($this->metricas->porSexo($desde, $hasta), self::SEXOS));
        $edades = self::conPorcentaje(self::traducir(
            self::ordenar($this->metricas->porEdad($desde, $hasta, (int) date('Y')), array_keys(self::EDADES)), self::EDADES));
        $porDia = $this->metricas->partidasPorDia($desde, $hasta);

        // Datos para los gráficos (Chart.js los lee del JSON de la página)
        $graficos = [
            'acierto' => ['etiquetas' => array_column(array_slice($usuarios, 0, 15), 'usuario'),
                          'valores' => array_column(array_slice($usuarios, 0, 15), 'porcentaje')],
            'paises' => ['etiquetas' => array_column(array_slice($paises, 0, 10), 'etiqueta'),
                         'valores' => array_column(array_slice($paises, 0, 10), 'n')],
            'sexo' => ['etiquetas' => array_column($sexos, 'etiqueta'), 'valores' => array_column($sexos, 'n')],
            'edad' => ['etiquetas' => array_column($edades, 'etiqueta'), 'valores' => array_column($edades, 'n')],
            'dias' => ['etiquetas' => array_map(fn($d) => date('d/m', strtotime($d['dia'])), $porDia),
                       'valores' => array_map(fn($d) => (int) $d['n'], $porDia)],
        ];

        $this->render->renderiza('admin', [
            'nav_admin' => true,
            'tab_metricas' => true,
            'periodos' => array_map(fn($k, $v) => ['valor' => $k, 'texto' => $v, 'elegido' => $k === $periodo],
                                    array_keys(self::PERIODOS), self::PERIODOS),
            'periodo_texto' => self::PERIODOS[$periodo],
            'periodo_descripcion' => $descripcion,
            'generado' => date('d/m/Y H:i'),
            'ind' => $ind,
            'usuarios' => $usuarios,
            'paises' => $paises,
            'sexos' => $sexos,
            'edades' => $edades,
            'hay_usuarios' => $usuarios !== [],
            'hay_demografia' => $paises !== [],
            'graficos_json' => json_encode($graficos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
        ]);
    }

    /** Últimas preguntas que respondieron los jugadores (opcional: de uno). */
    public function actividad(): void
    {
        $this->admin();
        $usuario = trim((string) Request::get('u', ''));
        $lista = array_map(fn($r) => $r + [
            'acerto' => (int) $r['correcta'] === 1,
            'tiempo' => (int) $r['fuera_de_tiempo'] === 1,
            'fecha' => date('d/m/Y H:i', strtotime($r['creada'])),
        ], $this->respuestas->ultimas(150, $usuario));

        $this->render->renderiza('adminActividad', [
            'nav_admin' => true,
            'tab_actividad' => true,
            'respuestas' => $lista,
            'usuario' => $usuario,
        ]);
    }

    // ── Auxiliares ────────────────────────────────────

    /** Exige rol ADMIN; cualquier otro vuelve al inicio (RBAC, punto 4.8 de la grilla). */
    private function admin(): array
    {
        $usuario = $this->usuarios->buscarPorId(Session::requerirLogin());
        if ($usuario === null || $usuario['rol'] !== 'admin') {
            Session::flash('error', 'Esa sección es solo para administradores.');
            Redirect::to('');
        }
        return $usuario;
    }

    /** [desde, hasta, texto] del período (calendario: hoy, esta semana desde el lunes, este mes, este año). */
    private static function rangoDe(string $periodo): array
    {
        $ahora = time();
        $desde = match ($periodo) {
            'dia' => strtotime('today', $ahora),
            'semana' => strtotime('monday this week', $ahora),
            'mes' => strtotime(date('Y-m-01', $ahora)),
            'anio' => strtotime(date('Y-01-01', $ahora)),
            default => null,
        };
        if ($desde === null) {
            return [null, null, 'Desde el inicio'];
        }
        return [date('Y-m-d H:i:s', $desde), null, 'Desde el ' . date('d/m/Y', $desde) . ' hasta hoy'];
    }

    /** Agrega a cada fila su % sobre el total (para las tablas). */
    private static function conPorcentaje(array $filas): array
    {
        $total = array_sum(array_map(fn($f) => (int) $f['n'], $filas));
        return array_map(fn($f) => ['etiqueta' => $f['etiqueta'], 'n' => (int) $f['n'],
                                    'porcentaje' => NivelService::porcentaje((int) $f['n'], $total)], $filas);
    }

    private static function traducir(array $filas, array $nombres): array
    {
        return array_map(fn($f) => ['etiqueta' => $nombres[$f['etiqueta']] ?? $f['etiqueta']] + $f, $filas);
    }

    /** Ordena los grupos de edad (menores → medio → jubilados) aunque alguno no tenga a nadie. */
    private static function ordenar(array $filas, array $orden): array
    {
        $por = array_column($filas, 'n', 'etiqueta');
        return array_map(fn($k) => ['etiqueta' => $k, 'n' => (int) ($por[$k] ?? 0)], $orden);
    }
}
