<?php

namespace app\controller;

use app\model\CategoriaModel;
use app\model\PreguntaModel;
use app\model\ReporteModel;
use app\model\SugerenciaModel;
use app\model\UsuarioModel;
use app\service\Dificultad;
use app\service\NivelService;
use app\service\PreguntaValidador;
use app\service\ReglasJuego;
use app\service\ReporteService;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * Panel del EDITOR (rol "editor"): todo lo que tiene que ver con las preguntas.
 * Un jugador, un admin o un visitante que pega estas URLs vuelve al inicio (RBAC).
 *
 *  Preguntas (ABM, paginado de a 25)
 *  GET  /editor/preguntas?categoria=&estado=&q=&orden=&p=  → listado paginado con jugadas, % de acierto y dificultad
 *  GET  /editor/nueva                → formulario de alta
 *  POST /editor/crear                → da de alta la pregunta
 *  GET  /editor/editar?id=           → modificar (texto, categoría, respuestas, correcta)
 *  POST /editor/guardar              → guarda la modificación
 *  POST /editor/activar              → dar de baja / volver a dar de alta (no se borra: conserva estadísticas)
 *
 *  Categorías (ABM)
 *  GET  /editor/categorias           → listado + alta
 *  POST /editor/guardarCategoria     → alta o modificación (nombre, emoji, color, descripción)
 *  POST /editor/estadoCategoria      → dar de baja / alta (las de baja no salen en la ruleta)
 *
 *  Reportes de los jugadores
 *  GET  /editor/reportes?estado=     → bandeja de preguntas reportadas
 *  POST /editor/resolverReporte      → "mantener" (la pregunta sigue activa) o "baja" (se desactiva)
 *
 *  Propuestas de los jugadores
 *  GET  /editor/propuestas           → bandeja por categoría
 *  GET  /editor/revisar?id=          → revisar y corregir antes de aprobar
 *  POST /editor/aprobar              → pasa a ser una pregunta del juego
 *  POST /editor/rechazar             → se descarta
 */
class EditorController
{
    private const POR_PAGINA = 25;
    private ?array $emojis = null;

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private CategoriaModel $categorias,
        private PreguntaModel $preguntas,
        private ReporteModel $reportes,
        private SugerenciaModel $sugerencias
    ) {
    }

    /** /editor → la lista de preguntas. */
    public function show(): void
    {
        $this->editor();
        Redirect::to('editor/preguntas');
    }

    // ════════════════════════════════════════════════
    //  Reportes (preguntas denunciadas)
    // ════════════════════════════════════════════════

    public function reportes(): void
    {
        $this->editor();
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
            'filtros_estado' => self::opciones(['pendiente' => 'Pendientes', 'revisado' => 'Dadas de baja', 'descartado' => 'Aprobadas'], $estado),
        ]);
    }

    /**
     * El editor decide qué hacer con una pregunta reportada:
     *  - "mantener": estaba bien → sigue activa y los reportes quedan resueltos
     *  - "baja": tenía un error → se desactiva (no sale más en el juego) y los reportes quedan resueltos
     */
    public function resolverReporte(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/reportes');
        $preguntaId = (int) Request::post('pregunta_id', 0);
        $accion = (string) Request::post('accion', '');

        if (!in_array($accion, ['mantener', 'baja'], true) || $this->preguntas->buscarConOpciones($preguntaId) === null) {
            Session::flash('error', 'Acción inválida.');
        } else {
            $this->preguntas->cambiarActiva($preguntaId, $accion === 'mantener');
            $this->reportes->resolver($preguntaId, $accion === 'mantener' ? 'descartado' : 'revisado');
            Session::flash('ok', $accion === 'mantener'
                ? "Pregunta #$preguntaId aprobada: sigue activa en el juego."
                : "Pregunta #$preguntaId dada de baja: ya no sale en el juego.");
        }
        Redirect::to($this->volver('editor/reportes'));
    }

    // ════════════════════════════════════════════════
    //  Preguntas
    // ════════════════════════════════════════════════

    public function preguntas(): void
    {
        $this->editor();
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
            'paginacion' => self::paginacion('editor/preguntas', $query, $pagina, $paginas),
            'volver' => $volver = 'editor/preguntas?' . ($query !== '' ? $query . '&' : '') . 'p=' . $pagina,
            'volver_url' => rawurlencode($volver),
        ]);
    }

    public function editar(): void
    {
        $this->editor();
        $pregunta = $this->preguntas->buscarConOpciones((int) Request::get('id', 0));
        if ($pregunta === null) {
            Session::flash('error', 'Esa pregunta no existe.');
            Redirect::to('editor/preguntas');
        }
        $fila = $this->preguntas->listar(['buscar' => (string) $pregunta['id']], 1, 0)[0] ?? [];

        $opciones = array_map(fn($o) => [
            'clave' => (int) $o['id'],
            'texto' => $o['texto'],
            'correcta' => (int) $o['es_correcta'] === 1,
        ], $pregunta['opciones']);

        $this->vista('panelPregunta', 'preguntas', [
            'es_edicion' => true,
            'accion' => 'editor/guardar',
            'id' => (int) $pregunta['id'],
            'activa' => (int) $pregunta['activa'] === 1,
            'enunciado' => $pregunta['enunciado'],
            'opciones' => self::numerar($opciones),
            'categorias' => $this->categoriasSelect((int) $pregunta['categoria_id']),
            'jugadas' => (int) ($fila['jugadas'] ?? 0),
            'acierto' => NivelService::porcentaje((int) ($fila['aciertos'] ?? 0), (int) ($fila['jugadas'] ?? 0)),
            'reportes' => (int) ($fila['reportes'] ?? 0),
            'volver' => $this->volver('editor/preguntas', 'GET'),
        ]);
    }

    public function guardar(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/preguntas');
        $id = (int) Request::post('id', 0);
        $pregunta = $this->preguntas->buscarConOpciones($id);
        if ($pregunta === null) {
            Session::flash('error', 'Esa pregunta no existe.');
            Redirect::to('editor/preguntas');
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

        $volver = 'editor/editar?id=' . $id . '&volver=' . rawurlencode($this->volver('editor/preguntas'));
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
        $this->editor();
        Session::exigirFormulario('editor/preguntas');
        $id = (int) Request::post('id', 0);
        $activa = Request::post('activa') === '1';
        if ($this->preguntas->buscarConOpciones($id) !== null) {
            $this->preguntas->cambiarActiva($id, $activa);
            Session::flash('ok', "Pregunta #$id " . ($activa ? 'activada: vuelve a salir en el juego.' : 'desactivada: ya no sale en el juego.'));
        }
        Redirect::to($this->volver('editor/preguntas'));
    }

    // ════════════════════════════════════════════════
    //  Alta de pregunta
    // ════════════════════════════════════════════════

    public function nueva(): void
    {
        $this->editor();
        $form = Session::get('editor_nueva') ?? [];
        Session::borrar('editor_nueva');
        $textos = $form['opciones'] ?? array_fill(0, ReglasJuego::OPCIONES_POR_PREGUNTA, '');
        $correcta = (int) ($form['correcta'] ?? 0);
        $opciones = [];
        foreach ($textos as $i => $texto) {
            $opciones[] = ['clave' => $i, 'texto' => $texto, 'correcta' => $i === $correcta];
        }
        $this->vista('panelPregunta', 'nueva', [
            'es_alta' => true,
            'accion' => 'editor/crear',
            'id' => 0,
            'enunciado' => $form['enunciado'] ?? '',
            'opciones' => self::numerar($opciones),
            'categorias' => $this->categoriasSelect((int) ($form['categoria_id'] ?? 0)),
            'volver' => 'editor/preguntas',
        ]);
    }

    public function crear(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/nueva');
        $categoriaId = (int) Request::post('categoria_id', 0);
        $enunciado = PreguntaValidador::limpiar(Request::texto('enunciado'));
        $textos = (array) Request::post('opcion', []);
        $opciones = [];
        for ($i = 0; $i < ReglasJuego::OPCIONES_POR_PREGUNTA; $i++) {
            $opciones[] = PreguntaValidador::limpiar((string) ($textos[$i] ?? ''));
        }
        $correcta = (int) Request::post('correcta', -1);

        $error = PreguntaValidador::validar($categoriaId, $this->idsCategorias(), $enunciado, $opciones);
        if ($error === null && !isset($opciones[$correcta])) {
            $error = 'Marcá cuál es la respuesta correcta.';
        }
        if ($error === null && $this->preguntas->existeEnunciado($enunciado)) {
            $error = 'Ya existe una pregunta con ese texto.';
        }
        if ($error !== null) {
            Session::flash('error', $error);
            Session::set('editor_nueva', ['categoria_id' => $categoriaId, 'enunciado' => $enunciado,
                                          'opciones' => $opciones, 'correcta' => $correcta]);
            Redirect::to('editor/nueva');
        }

        $id = $this->preguntas->crear($categoriaId, $enunciado, $opciones, $correcta);
        Session::flash('ok', "Pregunta #$id creada y activa en el juego.");
        Redirect::to('editor/nueva');
    }

    // ════════════════════════════════════════════════
    //  Categorías (ABM)
    // ════════════════════════════════════════════════

    public function categorias(): void
    {
        $this->editor();
        $editar = (int) Request::get('editar', 0);
        $lista = array_map(fn($c) => [
            'activa' => (int) $c['activa'] === 1,
            'editando' => (int) $c['id'] === $editar,
            'preguntas_activas' => (int) $c['preguntas_activas'],
            'preguntas_baja' => (int) $c['preguntas_baja'],
        ] + $c, $this->categorias->conConteos());

        $this->vista('panelCategorias', 'categorias', [
            'lista' => $lista,
            'minimo' => ReglasJuego::PREGUNTAS_POR_RONDA,
        ]);
    }

    /** Alta (id = 0) o modificación de una categoría. */
    public function guardarCategoria(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/categorias');
        $id = (int) Request::post('id', 0);
        $nombre = PreguntaValidador::limpiar(Request::texto('nombre'));
        $emoji = trim(Request::texto('emoji'));
        $color = strtoupper(trim(Request::texto('color')));
        $descripcion = PreguntaValidador::limpiar(Request::texto('descripcion'));

        $error = null;
        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 50) {
            $error = 'El nombre tiene que tener entre 3 y 50 caracteres.';
        } elseif ($emoji === '' || mb_strlen($emoji) > 4) {
            $error = 'Elegí un emoji para la categoría.';
        } elseif (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $error = 'El color tiene que ser del estilo #3A7BFF.';
        } elseif (mb_strlen($descripcion) > 120) {
            $error = 'La descripción puede tener hasta 120 caracteres.';
        } elseif ($this->categorias->existeNombre($nombre, $id)) {
            $error = 'Ya hay una categoría con ese nombre.';
        }

        if ($error !== null) {
            Session::flash('error', $error);
        } elseif ($id > 0) {
            $this->categorias->actualizar($id, $nombre, $emoji, $color, $descripcion);
            Session::flash('ok', "Categoría \"$nombre\" actualizada.");
        } else {
            $this->categorias->crear($nombre, $emoji, $color, $descripcion);
            Session::flash('ok', "Categoría \"$nombre\" creada. Cargale al menos " . ReglasJuego::PREGUNTAS_POR_RONDA
                . ' preguntas para que salga en la ruleta.');
        }
        Redirect::to('editor/categorias');
    }

    /** Baja / alta de una categoría. Siempre tienen que quedar al menos 3 jugables (la ronda de letra usa 3). */
    public function estadoCategoria(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/categorias');
        $id = (int) Request::post('id', 0);
        $activa = Request::post('activa') === '1';
        $categoria = $this->categorias->buscar($id);

        if ($categoria === null) {
            Session::flash('error', 'Esa categoría no existe.');
        } elseif (!$activa && count($this->categorias->paraJugar()) <= ReglasJuego::PREGUNTAS_POR_RONDA
                  && in_array($id, array_map('intval', array_column($this->categorias->paraJugar(), 'id')), true)) {
            Session::flash('error', 'No se puede: el juego necesita al menos ' . ReglasJuego::PREGUNTAS_POR_RONDA . ' categorías jugables.');
        } else {
            $this->categorias->cambiarActiva($id, $activa);
            Session::flash('ok', 'Categoría "' . $categoria['nombre'] . '" ' . ($activa ? 'dada de alta: vuelve a la ruleta.' : 'dada de baja: ya no sale en la ruleta.'));
        }
        Redirect::to('editor/categorias');
    }

    // ════════════════════════════════════════════════
    //  Propuestas de los jugadores
    // ════════════════════════════════════════════════

    public function propuestas(): void
    {
        $this->editor();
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
            'volver' => $volver = 'editor/propuestas?' . http_build_query(['estado' => $estado, 'categoria' => $categoria ?: null]),
            'volver_url' => rawurlencode($volver),
        ]);
    }

    public function revisar(): void
    {
        $this->editor();
        $s = $this->propuestaPendiente((int) Request::get('id', 0));
        $textos = [$s['correcta'], $s['incorrecta_1'], $s['incorrecta_2'], $s['incorrecta_3'], $s['incorrecta_4'], $s['incorrecta_5']];
        $opciones = array_map(fn($i, $t) => ['clave' => $i, 'texto' => $t, 'correcta' => $i === 0], array_keys($textos), $textos);

        $this->vista('panelPregunta', 'propuestas', [
            'es_propuesta' => true,
            'accion' => 'editor/aprobar',
            'id' => (int) $s['id'],
            'autor' => $s['nombre_usuario'],
            'fecha' => self::fecha($s['creada']),
            'enunciado' => $s['enunciado'],
            'opciones' => self::numerar($opciones),
            'categorias' => $this->categoriasSelect((int) $s['categoria_id']),
            'repetida' => $this->preguntas->existeEnunciado($s['enunciado']),
            'volver' => $this->volver('editor/propuestas', 'GET'),
        ]);
    }

    public function aprobar(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/propuestas');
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
            Redirect::to('editor/revisar?id=' . (int) $s['id'] . '&volver=' . rawurlencode($this->volver('editor/propuestas')));
        }

        $preguntaId = $this->preguntas->crear($categoriaId, $enunciado, $opciones, $correcta);
        $this->sugerencias->marcar((int) $s['id'], 'aprobada', $preguntaId);
        Session::flash('ok', "Propuesta aprobada: ya es la pregunta #$preguntaId del juego.");
        Redirect::to($this->volver('editor/propuestas'));
    }

    public function rechazar(): void
    {
        $this->editor();
        Session::exigirFormulario('editor/propuestas');
        $s = $this->propuestaPendiente((int) Request::post('id', 0));
        $this->sugerencias->marcar((int) $s['id'], 'rechazada');
        Session::flash('ok', 'Propuesta rechazada.');
        Redirect::to($this->volver('editor/propuestas'));
    }

    // ════════════════════════════════════════════════
    //  Auxiliares
    // ════════════════════════════════════════════════

    /**
     * Exige sesión con rol EDITOR. Un jugador o un visitante que pega la URL
     * (/editor/...) vuelve al inicio sin ver nada (RBAC, punto 4.8 de la grilla).
     */
    private function editor(): array
    {
        $usuario = $this->usuarios->buscarPorId(Session::requerirLogin());
        if ($usuario === null || $usuario['rol'] !== 'editor') {
            Session::flash('error', 'Esa sección es solo para editores.');
            Redirect::to('');
        }
        return $usuario;
    }

    private function vista(string $vista, string $pestania, array $datos): void
    {
        $this->render->renderiza($vista, $datos + [
            'nav_editor' => true,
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
            $dificultad = Dificultad::dePregunta((int) $fila['jugadas'], (int) $fila['aciertos']);
            $fila['dificultad'] = Dificultad::NOMBRES[$dificultad];
            $fila['dificultad_clave'] = $dificultad;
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

    private function propuestaPendiente(int $id): array
    {
        $s = $this->sugerencias->buscar($id);
        if ($s === null || $s['estado'] !== 'pendiente') {
            Session::flash('error', 'Esa propuesta no existe o ya fue revisada.');
            Redirect::to('editor/propuestas');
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
        return preg_match('#^editor(/[A-Za-z]+)?(\?[^\s<>"\']*)?$#', $volver) ? $volver : $porDefecto;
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
