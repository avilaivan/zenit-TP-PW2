<?php

namespace app\controller;

use app\model\CategoriaModel;
use app\model\PartidaModel;
use app\model\PreguntaModel;
use app\model\ReporteModel;
use app\model\RespuestaModel;
use app\model\SugerenciaModel;
use app\model\UsuarioModel;
use app\service\FotoPerfilService;
use app\service\NivelService;
use app\service\PreguntaValidador;
use app\service\ReglasJuego;
use app\service\ReporteService;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * Panel de administración. SOLO para cuentas con rol "admin":
 * un jugador que entra a /panel vuelve al lobby (y no ve el botón en el menú).
 *
 *  GET  /panel                       → resumen general
 *  GET  /panel/reportes?estado=      → preguntas denunciadas por los jugadores
 *  POST /panel/resolverReporte       → marcar los reportes de una pregunta como revisados o descartados
 *  GET  /panel/preguntas             → todas las preguntas con veces jugadas, % de acierto y reportes
 *  GET  /panel/editar?id=            → editar una pregunta (texto, categoría, respuestas, correcta)
 *  POST /panel/guardar               → guarda la edición
 *  POST /panel/activar               → activar / desactivar una pregunta (las desactivadas no salen en el juego)
 *  GET  /panel/actividad?u=          → últimas preguntas respondidas por los jugadores
 *  GET  /panel/propuestas            → preguntas propuestas por los jugadores, por categoría
 *  GET  /panel/revisar?id=           → revisar (y corregir) una propuesta antes de aprobarla
 *  POST /panel/aprobar               → la propuesta pasa a ser una pregunta del juego
 *  POST /panel/rechazar              → descarta la propuesta
 *  GET  /panel/usuarios?q=           → cuentas y roles
 *  POST /panel/rol                   → asignar rol jugador / admin
 *  POST /panel/banear                → banea una cuenta (hasta que se la desbanee)
 *  POST /panel/desbanear             → le devuelve el acceso
 *  POST /panel/eliminar              → borra la cuenta para siempre (con sus partidas y estadísticas)
 */
class PanelController
{
    private const POR_PAGINA = 50;
    private ?array $emojis = null;

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private CategoriaModel $categorias,
        private PreguntaModel $preguntas,
        private ReporteModel $reportes,
        private RespuestaModel $respuestas,
        private SugerenciaModel $sugerencias,
        private PartidaModel $partidas,
        private FotoPerfilService $fotos
    ) {
    }

    // ════════════════════════════════════════════════
    //  Resumen
    // ════════════════════════════════════════════════

    public function show(): void
    {
        $this->admin();
        $totales = $this->respuestas->totales();
        $cuentas = $this->usuarios->contarPorTipo();
        $preguntas = $this->preguntas->contarPorEstado();
        $partidas = $this->partidas->totales();

        $categorias = array_map(function (array $c) {
            $c = $this->decorar($c);
            $c['acierto'] = NivelService::porcentaje((int) $c['aciertos'], (int) $c['jugadas']);
            $c['pocas'] = (int) $c['activas'] < 10; // con pocas preguntas activas se repiten mucho
            return $c;
        }, $this->respuestas->porCategoria());

        $this->vista('panelResumen', 'resumen', [
            'stats' => [
                'jugadores' => $cuentas['jugadores'] ?? 0,
                'admins' => $cuentas['admins'] ?? 0,
                'sin_verificar' => $cuentas['sin_verificar'] ?? 0,
                'baneados' => $cuentas['baneados'] ?? 0,
                'partidas' => $partidas['terminadas'],
                'victorias' => $partidas['victorias'],
                'respuestas' => $totales['respuestas'],
                'acierto' => NivelService::porcentaje($totales['correctas'], $totales['respuestas']),
                'activas' => $preguntas['activas'] ?? 0,
                'inactivas' => $preguntas['inactivas'] ?? 0,
            ],
            'por_categoria' => $categorias,
            'dificiles' => $this->listaCorta(['orden' => 'dificiles', 'estado' => 'activas'], true),
            'mas_jugadas' => $this->listaCorta(['orden' => 'jugadas'], false),
        ]);
    }

    // ════════════════════════════════════════════════
    //  Reportes (preguntas denunciadas)
    // ════════════════════════════════════════════════

    public function reportes(): void
    {
        $this->admin();
        $estado = in_array(Request::get('estado'), ReporteModel::ESTADOS, true) ? Request::get('estado') : 'pendiente';
        $preguntas = $this->reportes->preguntasReportadas($estado);

        $detalles = [];
        foreach ($this->reportes->detalles(array_column($preguntas, 'id'), $estado) as $d) {
            $detalles[(int) $d['pregunta_id']][] = [
                'usuario' => $d['nombre_usuario'],
                'motivo' => ReporteService::MOTIVOS[$d['motivo']] ?? $d['motivo'],
                'detalle' => $d['detalle'],
                'fecha' => self::fecha($d['creado']),
            ];
        }
        foreach ($preguntas as &$p) {
            $p = $this->decorar($p);
            $p['lista'] = $detalles[(int) $p['id']] ?? [];
            $p['motivos'] = self::contarMotivos($p['lista']);
        }
        unset($p);

        $this->vista('panelReportes', 'reportes', [
            'preguntas' => $preguntas,
            'pendiente' => $estado === 'pendiente',
            'filtros_estado' => self::opciones(['pendiente' => 'Pendientes', 'revisado' => 'Resueltos', 'descartado' => 'Descartados'], $estado),
        ]);
    }

    public function resolverReporte(): void
    {
        $this->admin();
        Session::exigirFormulario('panel/reportes');
        $preguntaId = (int) Request::post('pregunta_id', 0);
        $accion = (string) Request::post('accion', '');

        if (!in_array($accion, ['revisado', 'descartado'], true)) {
            Session::flash('error', 'Acción inválida.');
        } else {
            $n = $this->reportes->resolver($preguntaId, $accion);
            Session::flash('ok', $n . ($n === 1 ? ' reporte marcado como ' : ' reportes marcados como ')
                . ($accion === 'revisado' ? 'resuelto.' : 'descartado.'));
        }
        Redirect::to($this->volver('panel/reportes'));
    }

    // ════════════════════════════════════════════════
    //  Preguntas
    // ════════════════════════════════════════════════

    public function preguntas(): void
    {
        $this->admin();
        $filtros = [
            'categoria' => (int) Request::get('categoria', 0),
            'estado' => in_array(Request::get('estado'), ['activas', 'inactivas'], true) ? Request::get('estado') : 'todas',
            'buscar' => trim((string) Request::get('q', '')),
            'orden' => isset(PreguntaModel::ORDENES[Request::get('orden')]) ? Request::get('orden') : 'id',
        ];
        $total = $this->preguntas->contarListado($filtros);
        [$pagina, $paginas, $desde] = self::paginar($total);

        $lista = array_map(fn($p) => $this->decorar($p), $this->preguntas->listar($filtros, self::POR_PAGINA, $desde));

        $query = http_build_query(['categoria' => $filtros['categoria'] ?: null, 'estado' => $filtros['estado'],
                                   'q' => $filtros['buscar'] ?: null, 'orden' => $filtros['orden']]);
        $this->vista('panelPreguntas', 'preguntas', [
            'preguntas' => $lista,
            'total' => $total,
            'buscar' => $filtros['buscar'],
            'categorias' => $this->categoriasSelect($filtros['categoria']),
            'filtros_estado' => self::opciones(['todas' => 'Todas', 'activas' => 'Activas', 'inactivas' => 'Desactivadas'], $filtros['estado']),
            'ordenes' => self::opciones([
                'id' => 'Número', 'jugadas' => 'Más jugadas', 'dificiles' => 'Más difíciles',
                'reportes' => 'Más reportadas', 'nuevas' => 'Más nuevas',
            ], $filtros['orden']),
            'paginacion' => self::paginacion('panel/preguntas', $query, $pagina, $paginas),
            'volver' => $volver = 'panel/preguntas?' . ($query !== '' ? $query . '&' : '') . 'p=' . $pagina,
            'volver_url' => rawurlencode($volver),
        ]);
    }

    public function editar(): void
    {
        $this->admin();
        $pregunta = $this->preguntas->buscarConOpciones((int) Request::get('id', 0));
        if ($pregunta === null) {
            Session::flash('error', 'Esa pregunta no existe.');
            Redirect::to('panel/preguntas');
        }
        $fila = $this->preguntas->listar(['buscar' => (string) $pregunta['id']], 1, 0)[0] ?? [];

        $opciones = array_map(fn($o) => [
            'clave' => (int) $o['id'],
            'texto' => $o['texto'],
            'correcta' => (int) $o['es_correcta'] === 1,
        ], $pregunta['opciones']);

        $this->vista('panelPregunta', 'preguntas', [
            'es_edicion' => true,
            'accion' => 'panel/guardar',
            'id' => (int) $pregunta['id'],
            'activa' => (int) $pregunta['activa'] === 1,
            'enunciado' => $pregunta['enunciado'],
            'opciones' => self::numerar($opciones),
            'categorias' => $this->categoriasSelect((int) $pregunta['categoria_id']),
            'jugadas' => (int) ($fila['jugadas'] ?? 0),
            'acierto' => NivelService::porcentaje((int) ($fila['aciertos'] ?? 0), (int) ($fila['jugadas'] ?? 0)),
            'reportes' => (int) ($fila['reportes'] ?? 0),
            'volver' => $this->volver('panel/preguntas', 'GET'),
        ]);
    }

    public function guardar(): void
    {
        $this->admin();
        Session::exigirFormulario('panel/preguntas');
        $id = (int) Request::post('id', 0);
        $pregunta = $this->preguntas->buscarConOpciones($id);
        if ($pregunta === null) {
            Session::flash('error', 'Esa pregunta no existe.');
            Redirect::to('panel/preguntas');
        }

        $textos = (array) Request::post('opcion', []);
        $opciones = [];
        foreach ($pregunta['opciones'] as $o) { // solo las opciones que son de esta pregunta
            $opciones[(int) $o['id']] = PreguntaValidador::limpiar((string) ($textos[$o['id']] ?? ''));
        }
        $correcta = (int) Request::post('correcta', 0);
        $categoriaId = (int) Request::post('categoria_id', 0);
        $enunciado = PreguntaValidador::limpiar(Request::texto('enunciado'));

        $error = PreguntaValidador::validar($categoriaId, $this->idsCategorias(), $enunciado, array_values($opciones));
        if ($error === null && !isset($opciones[$correcta])) {
            $error = 'Marcá cuál es la respuesta correcta.';
        }
        if ($error === null && $this->preguntas->existeEnunciado($enunciado, $id)) {
            $error = 'Ya hay otra pregunta con ese mismo texto.';
        }

        $volver = 'panel/editar?id=' . $id . '&volver=' . rawurlencode($this->volver('panel/preguntas'));
        if ($error !== null) {
            Session::flash('error', $error);
            Redirect::to($volver);
        }
        $this->preguntas->actualizar($id, $categoriaId, $enunciado, $opciones, $correcta);
        Session::flash('ok', "Pregunta #$id guardada.");
        Redirect::to($volver);
    }

    public function activar(): void
    {
        $this->admin();
        Session::exigirFormulario('panel/preguntas');
        $id = (int) Request::post('id', 0);
        $activa = Request::post('activa') === '1';
        if ($this->preguntas->buscarConOpciones($id) !== null) {
            $this->preguntas->cambiarActiva($id, $activa);
            Session::flash('ok', "Pregunta #$id " . ($activa ? 'activada: vuelve a salir en el juego.' : 'desactivada: ya no sale en el juego.'));
        }
        Redirect::to($this->volver('panel/preguntas'));
    }

    // ════════════════════════════════════════════════
    //  Actividad (qué preguntas se están jugando)
    // ════════════════════════════════════════════════

    public function actividad(): void
    {
        $this->admin();
        $usuario = trim((string) Request::get('u', ''));
        $lista = array_map(fn($r) => $this->decorar($r) + [
            'acerto' => (int) $r['correcta'] === 1,
            'tiempo' => (int) $r['fuera_de_tiempo'] === 1,
            'fecha' => self::fecha($r['creada'], true),
        ], $this->respuestas->ultimas(150, $usuario));

        $this->vista('panelActividad', 'actividad', [
            'respuestas' => $lista,
            'usuario' => $usuario,
        ]);
    }

    // ════════════════════════════════════════════════
    //  Propuestas de los jugadores
    // ════════════════════════════════════════════════

    public function propuestas(): void
    {
        $this->admin();
        $estado = in_array(Request::get('estado'), SugerenciaModel::ESTADOS, true) ? Request::get('estado') : 'pendiente';
        $categoria = (int) Request::get('categoria', 0);
        $cuenta = $this->sugerencias->contarPorCategoria($estado);

        $chips = [['id' => 0, 'nombre' => 'Todas', 'emoji' => '✦', 'color' => '#89F900',
                   'n' => array_sum($cuenta), 'elegida' => $categoria === 0]];
        foreach ($this->categorias->todas() as $c) {
            $chips[] = $c + ['n' => $cuenta[(int) $c['id']] ?? 0, 'elegida' => (int) $c['id'] === $categoria];
        }

        $lista = array_map(fn($s) => $this->decorar($s) + [
            'incorrectas' => [$s['incorrecta_1'], $s['incorrecta_2'], $s['incorrecta_3'], $s['incorrecta_4'], $s['incorrecta_5']],
            'fecha' => self::fecha($s['creada']),
            'repetida' => $estado === 'pendiente' && $this->preguntas->existeEnunciado($s['enunciado']),
        ], $this->sugerencias->listar($estado, $categoria));

        $this->vista('panelPropuestas', 'propuestas', [
            'propuestas' => $lista,
            'pendiente' => $estado === 'pendiente',
            'estado' => $estado,
            'chips' => $chips,
            'filtros_estado' => self::opciones(['pendiente' => 'Pendientes', 'aprobada' => 'Aprobadas', 'rechazada' => 'Rechazadas'], $estado),
            'volver' => $volver = 'panel/propuestas?' . http_build_query(['estado' => $estado, 'categoria' => $categoria ?: null]),
            'volver_url' => rawurlencode($volver),
        ]);
    }

    public function revisar(): void
    {
        $this->admin();
        $s = $this->propuestaPendiente((int) Request::get('id', 0));
        $textos = [$s['correcta'], $s['incorrecta_1'], $s['incorrecta_2'], $s['incorrecta_3'], $s['incorrecta_4'], $s['incorrecta_5']];
        $opciones = array_map(fn($i, $t) => ['clave' => $i, 'texto' => $t, 'correcta' => $i === 0], array_keys($textos), $textos);

        $this->vista('panelPregunta', 'propuestas', [
            'es_propuesta' => true,
            'accion' => 'panel/aprobar',
            'id' => (int) $s['id'],
            'autor' => $s['nombre_usuario'],
            'fecha' => self::fecha($s['creada']),
            'enunciado' => $s['enunciado'],
            'opciones' => self::numerar($opciones),
            'categorias' => $this->categoriasSelect((int) $s['categoria_id']),
            'repetida' => $this->preguntas->existeEnunciado($s['enunciado']),
            'volver' => $this->volver('panel/propuestas', 'GET'),
        ]);
    }

    public function aprobar(): void
    {
        $this->admin();
        Session::exigirFormulario('panel/propuestas');
        $s = $this->propuestaPendiente((int) Request::post('id', 0));

        // Si viene del formulario de revisión, se usan los textos corregidos; si no, los originales.
        $editada = Request::post('enunciado') !== null;
        $categoriaId = $editada ? (int) Request::post('categoria_id', 0) : (int) $s['categoria_id'];
        $enunciado = PreguntaValidador::limpiar($editada ? Request::texto('enunciado') : $s['enunciado']);
        $textos = $editada ? (array) Request::post('opcion', [])
            : [$s['correcta'], $s['incorrecta_1'], $s['incorrecta_2'], $s['incorrecta_3'], $s['incorrecta_4'], $s['incorrecta_5']];
        $opciones = [];
        for ($i = 0; $i < ReglasJuego::OPCIONES_POR_PREGUNTA; $i++) {
            $opciones[] = PreguntaValidador::limpiar((string) ($textos[$i] ?? ''));
        }
        $correcta = $editada ? (int) Request::post('correcta', -1) : 0;

        $error = PreguntaValidador::validar($categoriaId, $this->idsCategorias(), $enunciado, $opciones);
        if ($error === null && !isset($opciones[$correcta])) {
            $error = 'Marcá cuál es la respuesta correcta.';
        }
        if ($error === null && $this->preguntas->existeEnunciado($enunciado)) {
            $error = 'Ya existe una pregunta con ese texto. Cambiala o rechazá la propuesta.';
        }
        if ($error !== null) {
            Session::flash('error', $error);
            Redirect::to('panel/revisar?id=' . (int) $s['id'] . '&volver=' . rawurlencode($this->volver('panel/propuestas')));
        }

        $preguntaId = $this->preguntas->crear($categoriaId, $enunciado, $opciones, $correcta);
        $this->sugerencias->marcar((int) $s['id'], 'aprobada', $preguntaId);
        Session::flash('ok', "Propuesta aprobada: ya es la pregunta #$preguntaId del juego.");
        Redirect::to($this->volver('panel/propuestas'));
    }

    public function rechazar(): void
    {
        $this->admin();
        Session::exigirFormulario('panel/propuestas');
        $s = $this->propuestaPendiente((int) Request::post('id', 0));
        $this->sugerencias->marcar((int) $s['id'], 'rechazada');
        Session::flash('ok', 'Propuesta rechazada.');
        Redirect::to($this->volver('panel/propuestas'));
    }

    // ════════════════════════════════════════════════
    //  Usuarios y roles
    // ════════════════════════════════════════════════

    public function usuarios(): void
    {
        $yo = $this->admin();
        $buscar = trim((string) Request::get('q', ''));
        $total = $this->usuarios->contarListado($buscar);
        [$pagina, $paginas, $desde] = self::paginar($total);

        $lista = array_map(fn($u) => $u + [
            'es_admin' => $u['rol'] === 'admin',
            'baneado' => (int) $u['baneado'] === 1,
            'fecha_baneo' => self::fecha($u['baneado_el'] ?? null),
            'soy_yo' => (int) $u['id'] === (int) $yo['id'],
            'verificado' => (int) $u['activo'] === 1,
            'acierto' => NivelService::porcentaje((int) $u['correctas'], (int) $u['respondidas']),
            'fecha' => self::fecha($u['creado']),
        ], $this->usuarios->listar($buscar, self::POR_PAGINA, $desde));

        $query = http_build_query(['q' => $buscar ?: null]);
        $this->vista('panelUsuarios', 'usuarios', [
            'usuarios' => $lista,
            'total' => $total,
            'buscar' => $buscar,
            'paginacion' => self::paginacion('panel/usuarios', $query, $pagina, $paginas),
            'volver' => 'panel/usuarios?' . ($query !== '' ? $query . '&' : '') . 'p=' . $pagina,
        ]);
    }

    public function rol(): void
    {
        $yo = $this->admin();
        Session::exigirFormulario('panel/usuarios');
        $id = (int) Request::post('usuario_id', 0);
        $rol = (string) Request::post('rol', '');
        $usuario = $this->usuarios->buscarPorId($id);

        if ($usuario === null || !in_array($rol, UsuarioModel::ROLES, true)) {
            Session::flash('error', 'Datos inválidos.');
        } elseif ($id === (int) $yo['id']) {
            Session::flash('error', 'No podés cambiarte el rol a vos mismo (así nunca se queda el juego sin admin).');
        } elseif ($rol === 'admin' && (int) $usuario['baneado'] === 1) {
            Session::flash('error', 'Primero desbaneá la cuenta.');
        } else {
            $this->usuarios->cambiarRol($id, $rol);
            Session::flash('ok', $usuario['nombre_usuario'] . ($rol === 'admin' ? ' ahora es administrador.' : ' ahora es jugador.'));
        }
        Redirect::to($this->volver('panel/usuarios'));
    }

    public function banear(): void
    {
        $usuario = $this->cuentaDeJugador();
        $motivo = mb_substr(trim(preg_replace('/\s+/u', ' ', Request::texto('motivo'))), 0, 255);
        $this->usuarios->banear((int) $usuario['id'], $motivo !== '' ? $motivo : null);
        Session::flash('ok', $usuario['nombre_usuario'] . ' fue baneado: no puede entrar hasta que lo desbanees.');
        Redirect::to($this->volver('panel/usuarios'));
    }

    public function desbanear(): void
    {
        $usuario = $this->cuentaDeJugador();
        $this->usuarios->desbanear((int) $usuario['id']);
        Session::flash('ok', $usuario['nombre_usuario'] . ' fue desbaneado: ya puede volver a jugar.');
        Redirect::to($this->volver('panel/usuarios'));
    }

    public function eliminar(): void
    {
        $usuario = $this->cuentaDeJugador();
        // Se pide escribir el usuario para confirmar: así no se borra nadie por un clic sin querer.
        if (Request::texto('confirmar') !== $usuario['nombre_usuario']) {
            Session::flash('error', 'Para eliminar escribí exactamente el nombre de usuario: ' . $usuario['nombre_usuario']);
            Redirect::to($this->volver('panel/usuarios'));
        }
        $this->usuarios->eliminar((int) $usuario['id']); // partidas, estadísticas y reportes se borran solos (CASCADE)
        $this->fotos->borrar($usuario['foto_perfil']);
        Session::flash('ok', 'La cuenta ' . $usuario['nombre_usuario'] . ' fue eliminada.');
        Redirect::to($this->volver('panel/usuarios'));
    }

    /**
     * Cuenta sobre la que se banea / desbanea / elimina. Solo jugadores:
     * nunca la propia ni la de otro admin (primero hay que quitarle el admin).
     */
    private function cuentaDeJugador(): array
    {
        $yo = $this->admin();
        Session::exigirFormulario('panel/usuarios');
        $usuario = $this->usuarios->buscarPorId((int) Request::post('usuario_id', 0));
        if ($usuario === null) {
            Session::flash('error', 'Esa cuenta no existe.');
            Redirect::to($this->volver('panel/usuarios'));
        }
        if ((int) $usuario['id'] === (int) $yo['id'] || $usuario['rol'] === 'admin') {
            Session::flash('error', 'No se puede hacer eso con una cuenta admin. Primero quitale el rol de admin.');
            Redirect::to($this->volver('panel/usuarios'));
        }
        return $usuario;
    }

    // ════════════════════════════════════════════════
    //  Auxiliares
    // ════════════════════════════════════════════════

    /** Exige sesión de admin. Cualquier otro vuelve al lobby sin ver nada. */
    private function admin(): array
    {
        $usuario = $this->usuarios->buscarPorId(Session::requerirLogin());
        if ($usuario === null || $usuario['rol'] !== 'admin') {
            Session::flash('error', 'Esa sección es solo para administradores.');
            Redirect::to('');
        }
        return $usuario;
    }

    private function vista(string $vista, string $pestania, array $datos): void
    {
        $this->render->renderiza($vista, $datos + [
            'nav_panel' => true,
            'tab_' . $pestania => true,
            'pendientes_reportes' => $this->reportes->contarPendientes(),
            'pendientes_propuestas' => array_sum($this->sugerencias->contarPorCategoria('pendiente')),
        ]);
    }

    /** Agrega el emoji de la categoría (por slug), el % de acierto y "activa" como booleano. */
    private function decorar(array $fila): array
    {
        if (isset($fila['slug'])) {
            $fila['emoji'] = $this->emojis()[$fila['slug']] ?? '❔';
        }
        if (isset($fila['jugadas'])) {
            $fila['acierto'] = NivelService::porcentaje((int) $fila['aciertos'], (int) $fila['jugadas']);
            $fila['sin_jugar'] = (int) $fila['jugadas'] === 0;
        }
        if (isset($fila['activa'])) {
            $fila['activa'] = (int) $fila['activa'] === 1;
        }
        return $fila;
    }

    /** slug → emoji, leído una sola vez por petición. */
    private function emojis(): array
    {
        return $this->emojis ??= array_column($this->categorias->todas(), 'emoji', 'slug');
    }

    private function listaCorta(array $filtros, bool $minimoJugadas): array
    {
        $lista = $this->preguntas->listar($filtros, $minimoJugadas ? 40 : 5, 0);
        if ($minimoJugadas) { // "difícil" recién tiene sentido con algunas respuestas
            $lista = array_filter($lista, fn($p) => (int) $p['jugadas'] >= 5);
        }
        return array_map(fn($p) => $this->decorar($p), array_slice(array_values($lista), 0, 5));
    }

    private function propuestaPendiente(int $id): array
    {
        $s = $this->sugerencias->buscar($id);
        if ($s === null || $s['estado'] !== 'pendiente') {
            Session::flash('error', 'Esa propuesta no existe o ya fue revisada.');
            Redirect::to('panel/propuestas');
        }
        return $s;
    }

    private function idsCategorias(): array
    {
        return array_map('intval', array_column($this->categorias->todas(), 'id'));
    }

    private function categoriasSelect(int $elegida): array
    {
        return array_map(fn($c) => $c + ['elegida' => (int) $c['id'] === $elegida], $this->categorias->todas());
    }

    /** A dónde volver después de una acción (solo rutas del panel). */
    private function volver(string $porDefecto, string $metodo = 'POST'): string
    {
        $volver = (string) ($metodo === 'POST' ? Request::post('volver', Request::get('volver', '')) : Request::get('volver', ''));
        return preg_match('#^panel(/[A-Za-z]+)?(\?[^\s<>"\']*)?$#', $volver) ? $volver : $porDefecto;
    }

    private static function opciones(array $opciones, string $elegida): array
    {
        $lista = [];
        foreach ($opciones as $valor => $texto) {
            $lista[] = ['valor' => $valor, 'texto' => $texto, 'elegida' => (string) $valor === $elegida];
        }
        return $lista;
    }

    private static function numerar(array $opciones): array
    {
        foreach ($opciones as $i => &$o) {
            $o['letra'] = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'][$i] ?? (string) ($i + 1);
        }
        return $opciones;
    }

    private static function contarMotivos(array $lista): array
    {
        $cuenta = array_count_values(array_column($lista, 'motivo'));
        arsort($cuenta);
        return array_map(fn($m, $n) => ['motivo' => $m, 'n' => $n], array_keys($cuenta), $cuenta);
    }

    /** [página actual, total de páginas, desde] */
    private static function paginar(int $total): array
    {
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = min($paginas, max(1, (int) Request::get('p', 1)));
        return [$pagina, $paginas, ($pagina - 1) * self::POR_PAGINA];
    }

    private static function paginacion(string $ruta, string $query, int $pagina, int $paginas): ?array
    {
        if ($paginas <= 1) {
            return null;
        }
        $url = fn(int $p) => $ruta . '?' . ($query !== '' ? $query . '&' : '') . 'p=' . $p;
        return [
            'pagina' => $pagina,
            'paginas' => $paginas,
            'anterior' => $pagina > 1 ? $url($pagina - 1) : null,
            'siguiente' => $pagina < $paginas ? $url($pagina + 1) : null,
        ];
    }

    private static function fecha(?string $fecha, bool $conHora = true): string
    {
        return $fecha ? date($conHora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($fecha)) : '';
    }
}
