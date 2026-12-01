<?php

namespace app\service;

use app\model\CategoriaModel;
use app\model\EstadisticaModel;
use app\model\PartidaModel;
use app\model\PreguntaModel;
use app\model\PreguntaVistaModel;
use app\model\RespuestaModel;
use DomainException;

/**
 * Lógica del modo individual (offline) de ZENIT.
 *
 * Flujo de la partida (fases):
 *
 *   GIRAR ──► la ruleta saca:
 *     · una categoría     → PREGUNTA ×3 → si acierta 2+ supera la ronda; si no, pierde 1 vida
 *     · ronda de LETRA    → (tras 3 rondas superadas) 3 preguntas de 3 categorías distintas;
 *                           si acierta 2 de 3 → PREMIO
 *     · la categoría Z    → (muy rara) PREMIO directo, sin preguntas
 *   PREMIO ──► elige 1 letra de ZENIT o 1 corazón ──► GIRAR
 *   FIN ──► sin vidas (derrota) o con las 5 letras Z-E-N-I-T (victoria)
 *
 * Las categorías nunca se eliminan del sorteo.
 * Las preguntas no se repiten para un jugador hasta que vio todas las de esa categoría.
 */
class JuegoService
{
    public const FASE_GIRAR = 'girar';
    public const FASE_PREGUNTA = 'pregunta';
    public const FASE_PREMIO = 'premio';
    public const FASE_FIN = 'fin';

    private const LETRAS_OPCION = ['A', 'B', 'C', 'D', 'E', 'F'];

    /** Al empezar un ciclo nuevo de una categoría, las últimas N vistas siguen bloqueadas. */
    private const RECIENTES_SIN_REPETIR = 12;

    /**
     * Si el jugador deja una pregunta abierta (cierra la pestaña, se va) y vuelve después de
     * este tiempo de más, la partida se da por PERDIDA (punto 4.2 de la grilla).
     * Entre el límite y este margen, la respuesta solo cuenta como incorrecta (red lenta, pestaña dormida).
     */
    private const SEGUNDOS_ABANDONO = 15;

    public function __construct(
        private EstadoJuego $almacen,
        private RuletaService $ruleta,
        private CategoriaModel $categorias,
        private PreguntaModel $preguntas,
        private EstadisticaModel $estadisticas,
        private PartidaModel $partidas,
        private PreguntaVistaModel $vistas,
        private RespuestaModel $respuestas
    ) {
    }

    // ════════════════════════════════════════════════
    //  Acciones públicas (cada una = un endpoint)
    // ════════════════════════════════════════════════

    /** Estado actual para dibujar la pantalla (null si no hay partida). */
    public function estado(int $usuarioId): ?array
    {
        try {
            $estado = $this->cargar($usuarioId);
        } catch (DomainException) {
            return null; // la cerró otra pestaña: no hay partida para mostrar
        }
        return $estado ? $this->publico($estado) : null;
    }

    public function iniciar(int $usuarioId): array
    {
        $this->abandonar($usuarioId); // una partida a medias cuenta como derrota
        // Una única partida en curso por jugador (punto 4.5): si quedó otra abierta en otra
        // pestaña o dispositivo, se da por perdida y esa sesión ya no puede seguir jugándola.
        $this->partidas->cerrarAbiertas($usuarioId);
        $estado = EstadoJuego::nuevo($this->partidas->crear($usuarioId), $usuarioId);
        $this->almacen->guardar($estado);
        return $this->publico($estado);
    }

    public function girar(int $usuarioId): array
    {
        $estado = $this->exigirFase($usuarioId, self::FASE_GIRAR);
        $categorias = $this->categorias->paraJugar(); // solo activas y con preguntas

        if ($estado['rondas_superadas'] >= ReglasJuego::RONDAS_PARA_LETRA) {
            $ganador = RuletaService::ITEM_LETRA;
            $estado['ronda'] = $this->rondaDeLetra($estado, $categorias);
            $estado['fase'] = self::FASE_PREGUNTA;
        } elseif ($this->ruleta->saleZ($estado['prob_z'])) {
            // ¡Categoría Z! Te ahorra las 3 rondas: premio directo.
            $ganador = RuletaService::ITEM_Z;
            $estado['prob_z'] = ReglasJuego::PROB_Z_BASE;
            $estado['rondas_superadas'] = 0;
            $estado['origen_premio'] = 'z';
            $estado['fase'] = self::FASE_PREMIO;
        } else {
            $categoria = $this->ruleta->categoriaAlAzar($categorias);
            $ganador = RuletaService::paraTira($categoria);
            $estado['ronda'] = $this->rondaDeCategoria($estado, $categoria);
            $estado['fase'] = self::FASE_PREGUNTA;
        }

        $this->almacen->guardar($estado);
        return [
            'tira' => $this->ruleta->armarTira($categorias, $ganador),
            'posicion' => RuletaService::POSICION_GANADOR,
            'resultado' => $ganador,
            'estado' => $this->publico($estado),
        ];
    }

    /** Pregunta actual SIN la respuesta correcta. Arranca el reloj la primera vez. */
    public function pregunta(int $usuarioId): array
    {
        $estado = $this->exigirFase($usuarioId, self::FASE_PREGUNTA);
        $ronda = &$estado['ronda'];
        $pregunta = $this->preguntaEnCurso($estado);

        if ($ronda['orden'] === null) {
            $ids = array_column($pregunta['opciones'], 'id');
            shuffle($ids); // las opciones salen mezcladas
            $ronda['orden'] = $ids;
        }
        if ($ronda['inicio'] === null) {
            $ronda['inicio'] = microtime(true);
        }
        $orden = $ronda['orden'];
        $transcurrido = microtime(true) - $ronda['inicio'];
        unset($ronda); // cortar la referencia antes de guardar
        $categoria = $this->categorias->buscar((int) $pregunta['categoria_id']);
        $this->almacen->guardar($estado);

        $textos = array_column($pregunta['opciones'], 'texto', 'id');
        $opciones = [];
        foreach ($orden as $i => $id) {
            $opciones[] = ['id' => (int) $id, 'letra' => self::LETRAS_OPCION[$i], 'texto' => $textos[$id]];
        }

        $stats = $this->respuestas->estadisticasDe([(int) $pregunta['id']])[(int) $pregunta['id']] ?? ['jugadas' => 0, 'aciertos' => 0];
        return [
            'enunciado' => $pregunta['enunciado'],
            'dificultad' => Dificultad::NOMBRES[Dificultad::dePregunta($stats['jugadas'], $stats['aciertos'])],
            'categoria' => RuletaService::paraTira($categoria),
            'opciones' => $opciones,
            'tiempo_total' => ReglasJuego::SEGUNDOS_POR_PREGUNTA,
            'tiempo_restante' => max(0, ReglasJuego::SEGUNDOS_POR_PREGUNTA - $transcurrido),
            'estado' => $this->publico($estado),
        ];
    }

    /** @param int|null $opcionId null = se acabó el tiempo */
    public function responder(int $usuarioId, ?int $opcionId): array
    {
        $estado = $this->exigirFase($usuarioId, self::FASE_PREGUNTA);
        $ronda = &$estado['ronda'];
        if ($ronda['inicio'] === null) {
            throw new DomainException('Primero hay que pedir la pregunta.');
        }

        $pregunta = $this->preguntaEnCurso($estado);
        $idCorrecta = $this->idOpcionCorrecta($pregunta);
        $fueraDeTiempo = microtime(true) - $ronda['inicio']
            > ReglasJuego::SEGUNDOS_POR_PREGUNTA + ReglasJuego::SEGUNDOS_DE_GRACIA;
        $acerto = !$fueraDeTiempo && $opcionId === $idCorrecta;

        $this->registrarRespuesta($estado, $pregunta, $acerto, $fueraDeTiempo);

        // Avanzar a la siguiente pregunta de la ronda
        $ronda['indice']++;
        $ronda['inicio'] = null;
        $ronda['orden'] = null;
        unset($ronda); // cortar la referencia antes de reemplazar la ronda

        $resumen = null;
        if ($estado['ronda']['indice'] >= count($estado['ronda']['preguntas'])) {
            $resumen = $this->cerrarRonda($estado);
        }

        $this->almacen->guardar($estado);
        return [
            'correcta' => $acerto,
            'fuera_de_tiempo' => $fueraDeTiempo,
            'opcion_correcta' => $idCorrecta,
            'resumen_ronda' => $resumen,
            'estado' => $this->publico($estado),
        ];
    }

    /** @param string $eleccion "letra" | "vida" */
    public function elegirPremio(int $usuarioId, string $eleccion): array
    {
        $estado = $this->exigirFase($usuarioId, self::FASE_PREMIO);

        if ($eleccion === 'letra') {
            $estado['letras'] .= ReglasJuego::PALABRA[strlen($estado['letras'])];
            $this->sumarPuntos($estado, ReglasJuego::PUNTOS_LETRA);
        } elseif ($eleccion === 'vida' && $estado['vidas'] < ReglasJuego::VIDAS_MAXIMAS) {
            $estado['vidas']++;
        } else {
            throw new DomainException('Elección de premio inválida.');
        }

        $estado['origen_premio'] = null;
        $estado['fase'] = self::FASE_GIRAR;
        if ($estado['letras'] === ReglasJuego::PALABRA) {
            $this->finalizar($estado, 'victoria');
        }

        $this->almacen->guardar($estado);
        return ['estado' => $this->publico($estado)];
    }

    /** Termina la partida en curso (cuenta como derrota) y limpia la sesión. */
    public function abandonar(int $usuarioId): void
    {
        try {
            $estado = $this->cargar($usuarioId);
        } catch (DomainException) {
            $estado = null; // ya la había cerrado otra pestaña/dispositivo: no hay nada que abandonar
        }
        if ($estado && $estado['fase'] !== self::FASE_FIN) {
            $this->finalizar($estado, 'derrota');
        }
        $this->almacen->borrar();
    }

    // ════════════════════════════════════════════════
    //  Rondas
    // ════════════════════════════════════════════════

    private function rondaDeCategoria(array &$estado, array $categoria): array
    {
        $ids = $this->elegirPreguntas($estado, (int) $categoria['id'], ReglasJuego::PREGUNTAS_POR_RONDA);
        return self::nuevaRonda('categoria', RuletaService::paraTira($categoria), $ids);
    }

    /** 3 preguntas de 3 categorías distintas (1 de cada una). */
    private function rondaDeLetra(array &$estado, array $categorias): array
    {
        $ids = [];
        foreach ($this->ruleta->categoriasDistintas($categorias, ReglasJuego::PREGUNTAS_POR_RONDA) as $categoria) {
            $ids[] = $this->elegirPreguntas($estado, (int) $categoria['id'], 1)[0];
        }
        return self::nuevaRonda('letra', null, $ids);
    }

    private static function nuevaRonda(string $tipo, ?array $categoria, array $preguntas): array
    {
        return [
            'tipo' => $tipo,
            'categoria' => $categoria,
            'preguntas' => $preguntas,
            'indice' => 0,
            'aciertos' => 0,
            'inicio' => null, // momento en que se mostró la pregunta (reloj del servidor)
            'orden' => null,  // orden mezclado de las opciones
        ];
    }

    /** Evalúa la ronda terminada y devuelve un resumen para mostrar. */
    private function cerrarRonda(array &$estado): array
    {
        $ronda = $estado['ronda'];
        $total = count($ronda['preguntas']);
        $resumen = ['tipo' => $ronda['tipo'], 'aciertos' => $ronda['aciertos'], 'total' => $total,
                    'vida_perdida' => false, 'letra_desbloqueada' => false, 'premio' => false];

        if ($ronda['tipo'] === 'categoria') {
            $resumen['superada'] = $ronda['aciertos'] >= ReglasJuego::MINIMO_ACIERTOS;
            if ($resumen['superada']) {
                $estado['rondas_superadas']++;
                $this->sumarPuntos($estado, ReglasJuego::PUNTOS_RONDA_SUPERADA);
                $resumen['letra_desbloqueada'] = $estado['rondas_superadas'] >= ReglasJuego::RONDAS_PARA_LETRA;
            } else {
                $estado['vidas']--;
                $resumen['vida_perdida'] = true;
            }
        } else {
            // Ronda de letra: alcanza con 2 de 3. Pase lo que pase, el contador vuelve a 0.
            $resumen['superada'] = $ronda['aciertos'] >= ReglasJuego::MINIMO_ACIERTOS_LETRA;
            $estado['rondas_superadas'] = 0;
            if ($resumen['superada']) {
                $estado['origen_premio'] = 'letra';
                $estado['fase'] = self::FASE_PREMIO;
                $resumen['premio'] = true;
            }
        }

        // Se guardan las preguntas de esta ronda: son las únicas que se pueden reportar ahora.
        $estado['ultima_ronda'] = ['preguntas' => $ronda['preguntas'], 'reportada' => false];
        $resumen['preguntas'] = $this->preguntasParaReporte($ronda['preguntas']);

        $estado['ronda'] = null;
        if ($estado['vidas'] <= 0) {
            $this->finalizar($estado, 'derrota');
        } elseif ($estado['fase'] !== self::FASE_PREMIO) {
            $estado['fase'] = self::FASE_GIRAR;
        }
        return $resumen;
    }

    /** Enunciado y categoría de cada pregunta de la ronda (para elegir cuál reportar). */
    private function preguntasParaReporte(array $ids): array
    {
        $lista = [];
        foreach ($ids as $i => $id) {
            $pregunta = $this->preguntas->buscarConOpciones($id);
            $categoria = $this->categorias->buscar((int) $pregunta['categoria_id']);
            $lista[] = [
                'numero' => $i + 1,
                'enunciado' => $pregunta['enunciado'],
                'categoria' => $categoria['nombre'],
                'color' => $categoria['color'],
            ];
        }
        return $lista;
    }

    /**
     * Elige preguntas que el jugador NO vio todavía, ni en esta partida ni en las anteriores.
     *
     * Ejemplo con 40 preguntas de Historia: las primeras 40 que le toquen al jugador son
     * todas distintas. Recién cuando las vio todas, su historial de Historia se reinicia
     * y vuelven a salir (en otro orden). Dentro de una misma partida nunca se repiten.
     */
    private function elegirPreguntas(array &$estado, int $categoriaId, int $cantidad): array
    {
        $usuarioId = $estado['usuario_id'];
        $todas = $this->preguntas->idsPorCategoria($categoriaId);
        $yaVistas = array_merge($estado['vistas'], $this->vistas->deCategoria($usuarioId, $categoriaId));
        $disponibles = array_values(array_diff($todas, $yaVistas));

        $elegidas = array_slice($this->ordenarPorDificultad($disponibles, $usuarioId), 0, $cantidad);

        if (count($elegidas) < $cantidad) {
            // Ya vio (casi) todas las de esta categoría: se usan primero las que le
            // quedaban sin ver y se completa con un ciclo nuevo (sin repetir las de esta partida).
            $recientes = $this->vistas->reiniciarCategoria($usuarioId, $categoriaId, self::RECIENTES_SIN_REPETIR);
            $resto = array_values(array_diff($todas, $estado['vistas'], $elegidas, $recientes));
            if (count($elegidas) + count($resto) < $cantidad) {
                // Partida muy larga: ya salieron todas en esta misma partida.
                $estado['vistas'] = array_values(array_diff($estado['vistas'], $todas));
                $resto = array_values(array_diff($todas, $elegidas));
            }
            shuffle($resto);
            $elegidas = array_merge($elegidas, array_slice($resto, 0, $cantidad - count($elegidas)));
        }
        if ($elegidas === []) {
            throw new DomainException('No hay preguntas cargadas para esta categoría.');
        }

        $estado['vistas'] = array_merge($estado['vistas'], $elegidas);
        $this->vistas->marcar($usuarioId, $elegidas);
        return $elegidas;
    }

    /**
     * Dificultad dinámica (punto 3.6): primero van las preguntas de la dificultad que le toca
     * al jugador según su % de aciertos; después, como reserva, las demás (todas mezcladas).
     */
    private function ordenarPorDificultad(array $ids, int $usuarioId): array
    {
        $jugador = $this->respuestas->totalesDe($usuarioId);
        $objetivo = Dificultad::paraJugador($jugador['respondidas'], $jugador['correctas']);
        $stats = $this->respuestas->estadisticasDe($ids);

        $acordes = [];
        $resto = [];
        foreach ($ids as $id) {
            $s = $stats[$id] ?? ['jugadas' => 0, 'aciertos' => 0];
            if (Dificultad::dePregunta($s['jugadas'], $s['aciertos']) === $objetivo) {
                $acordes[] = $id;
            } else {
                $resto[] = $id;
            }
        }
        shuffle($acordes);
        shuffle($resto);
        return array_merge($acordes, $resto);
    }

    // ════════════════════════════════════════════════
    //  Puntos, estadísticas y fin de partida
    // ════════════════════════════════════════════════

    private function registrarRespuesta(array &$estado, array $pregunta, bool $acerto, bool $fueraDeTiempo): void
    {
        $estado['respondidas']++;
        $this->estadisticas->registrarRespuesta($estado['usuario_id'], (int) $pregunta['categoria_id'], $acerto);
        // Historial por pregunta: veces jugada y % de acierto (Panel → Preguntas y Actividad)
        $this->respuestas->registrar($estado['partida_id'], $estado['usuario_id'], (int) $pregunta['id'], $acerto, $fueraDeTiempo);
        $this->partidas->sumar($estado['partida_id'], 0, 1, $acerto ? 1 : 0);

        if ($acerto) {
            $estado['correctas']++;
            $estado['ronda']['aciertos']++;
            $estado['prob_z'] = min(ReglasJuego::PROB_Z_MAXIMA, $estado['prob_z'] + ReglasJuego::PROB_Z_POR_ACIERTO);
            $this->sumarPuntos($estado, ReglasJuego::PUNTOS_ACIERTO);
        }
    }

    /** Los puntos se guardan al instante: si se corta la luz, no se pierden. */
    private function sumarPuntos(array &$estado, int $puntos): void
    {
        $estado['puntos'] += $puntos;
        $this->estadisticas->sumarPuntos($estado['usuario_id'], $puntos);
        $this->partidas->sumar($estado['partida_id'], $puntos); // ranking del mes al instante
    }

    private function finalizar(array &$estado, string $resultado): void
    {
        if ($resultado === 'victoria') {
            $this->sumarPuntos($estado, ReglasJuego::PUNTOS_VICTORIA);
        }
        $estado['fase'] = self::FASE_FIN;
        $estado['resultado'] = $resultado;
        $estado['ronda'] = null;

        $this->partidas->cerrar(
            $estado['partida_id'],
            $resultado,
            $estado['puntos'],
            $estado['letras'],
            $estado['respondidas'],
            $estado['correctas']
        );
        $this->estadisticas->registrarPartidaTerminada($estado['usuario_id'], $resultado === 'victoria');
    }

    // ════════════════════════════════════════════════
    //  Auxiliares
    // ════════════════════════════════════════════════

    /** Estado de la sesión, solo si pertenece a este usuario. */
    private function cargar(int $usuarioId): ?array
    {
        $estado = $this->almacen->obtener();
        if (!$estado || $estado['usuario_id'] !== $usuarioId) {
            return null;
        }
        if ($estado['fase'] === self::FASE_FIN) {
            return $estado;
        }

        // ¿La cerró otra pestaña/dispositivo al empezar una partida nueva? (una sola en curso)
        if (!$this->partidas->sigueEnCurso($estado['partida_id'])) {
            $this->almacen->borrar();
            throw new DomainException('Esta partida se cerró porque empezaste otra en otra pestaña o dispositivo.');
        }

        // ¿Dejó una pregunta abierta y volvió mucho después? → partida perdida (el reloj es del servidor).
        $inicio = $estado['ronda']['inicio'] ?? null;
        if ($estado['fase'] === self::FASE_PREGUNTA && $inicio !== null
            && microtime(true) - $inicio > ReglasJuego::SEGUNDOS_POR_PREGUNTA + self::SEGUNDOS_ABANDONO) {
            $estado['abandono_por_tiempo'] = true;
            $this->finalizar($estado, 'derrota');
            $this->almacen->guardar($estado);
        }
        return $estado;
    }

    private function exigirFase(int $usuarioId, string $fase): array
    {
        $estado = $this->cargar($usuarioId);
        if ($estado === null || $estado['fase'] !== $fase) {
            throw new DomainException('Acción no válida en este momento de la partida.');
        }
        return $estado;
    }

    private function preguntaEnCurso(array $estado): array
    {
        $ronda = $estado['ronda'];
        $pregunta = $this->preguntas->buscarConOpciones($ronda['preguntas'][$ronda['indice']]);
        if ($pregunta === null) {
            throw new DomainException('La pregunta ya no existe.');
        }
        return $pregunta;
    }

    private function idOpcionCorrecta(array $pregunta): int
    {
        foreach ($pregunta['opciones'] as $opcion) {
            if ((int) $opcion['es_correcta'] === 1) {
                return (int) $opcion['id'];
            }
        }
        throw new DomainException('La pregunta no tiene respuesta correcta cargada.');
    }

    /** Lo que ve el navegador: nunca incluye respuestas ni ids de preguntas. */
    private function publico(array $estado): array
    {
        $letras = [];
        foreach (str_split(ReglasJuego::PALABRA) as $i => $letra) {
            $letras[] = ['letra' => $letra, 'obtenida' => $i < strlen($estado['letras'])];
        }

        $ronda = $estado['ronda'];
        return [
            'fase' => $estado['fase'],
            'vidas' => $estado['vidas'],
            'vidas_maximas' => ReglasJuego::VIDAS_MAXIMAS,
            'letras' => $letras,
            'cantidad_letras' => strlen($estado['letras']),
            'proxima_letra' => ReglasJuego::PALABRA[strlen($estado['letras'])] ?? null,
            'puntos' => $estado['puntos'],
            'respondidas' => $estado['respondidas'],
            'correctas' => $estado['correctas'],
            'prob_z' => round($estado['prob_z'] * 100, 1),
            'rondas_superadas' => $estado['rondas_superadas'],
            'rondas_para_letra' => ReglasJuego::RONDAS_PARA_LETRA,
            'minimo_aciertos' => ReglasJuego::MINIMO_ACIERTOS,
            'minimo_aciertos_letra' => ReglasJuego::MINIMO_ACIERTOS_LETRA,
            'origen_premio' => $estado['origen_premio'],
            'puede_elegir_vida' => $estado['vidas'] < ReglasJuego::VIDAS_MAXIMAS,
            'resultado' => $estado['resultado'],
            'abandono_por_tiempo' => $estado['abandono_por_tiempo'] ?? false,
            'ronda' => $ronda === null ? null : [
                'tipo' => $ronda['tipo'],
                'categoria' => $ronda['categoria'],
                'numero' => $ronda['indice'] + 1,
                'total' => count($ronda['preguntas']),
                'aciertos' => $ronda['aciertos'],
            ],
        ];
    }
}
