<?php

namespace app\model;

use MyDatabase;

/**
 * Cada respuesta dada en el juego (qué pregunta, quién, si acertó).
 * Con esto el Panel muestra cuántas veces se jugó cada pregunta, su % de acierto
 * y la actividad reciente de los jugadores.
 */
class RespuestaModel
{
    public function __construct(private MyDatabase $db)
    {
    }

    public function registrar(int $partidaId, int $usuarioId, int $preguntaId, bool $correcta, bool $fueraDeTiempo): void
    {
        $this->db->execute(
            'INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, fuera_de_tiempo) VALUES (?, ?, ?, ?, ?)',
            [$partidaId, $usuarioId, $preguntaId, $correcta ? 1 : 0, $fueraDeTiempo ? 1 : 0]
        );
    }

    /** Últimas respuestas (opcional: de un jugador). */
    public function ultimas(int $cantidad, string $usuario = ''): array
    {
        $cantidad = max(1, min(300, $cantidad));
        $where = '';
        $parametros = [];
        if ($usuario !== '') {
            $where = 'WHERE u.nombre_usuario = ?';
            $parametros[] = $usuario;
        }
        return $this->db->queryAll(
            "SELECT r.id, r.correcta, r.fuera_de_tiempo, r.creada, r.pregunta_id,
                    u.nombre_usuario, p.enunciado, c.nombre AS categoria, c.color, c.slug
             FROM respuesta r
             JOIN usuario u   ON u.id = r.usuario_id
             JOIN pregunta p  ON p.id = r.pregunta_id
             JOIN categoria c ON c.id = p.categoria_id
             $where
             ORDER BY r.id DESC
             LIMIT $cantidad",
            $parametros
        );
    }

    /** Totales generales: ['respuestas' => n, 'correctas' => n]. */
    public function totales(): array
    {
        $fila = $this->db->queryOne('SELECT COUNT(*) AS respuestas, COALESCE(SUM(correcta), 0) AS correctas FROM respuesta');
        return array_map('intval', $fila);
    }

    /** Por categoría: preguntas activas/inactivas, veces jugadas y aciertos. */
    public function porCategoria(): array
    {
        return $this->db->queryAll(
            'SELECT c.id, c.slug, c.nombre, c.color,
                    (SELECT COUNT(*) FROM pregunta p WHERE p.categoria_id = c.id AND p.activa = 1) AS activas,
                    (SELECT COUNT(*) FROM pregunta p WHERE p.categoria_id = c.id AND p.activa = 0) AS inactivas,
                    (SELECT COUNT(*) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id WHERE p.categoria_id = c.id) AS jugadas,
                    (SELECT COALESCE(SUM(r.correcta), 0) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id WHERE p.categoria_id = c.id) AS aciertos
             FROM categoria c
             ORDER BY c.id'
        );
    }

    // ── Dificultad dinámica (punto 3.6) ───────────────

    /** [pregunta_id => ['jugadas' => n, 'aciertos' => n]] de las preguntas pedidas. */
    public function estadisticasDe(array $preguntaIds): array
    {
        if ($preguntaIds === []) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($preguntaIds), '?'));
        $filas = $this->db->queryAll(
            "SELECT pregunta_id, COUNT(*) AS jugadas, SUM(correcta) AS aciertos
             FROM respuesta WHERE pregunta_id IN ($marcas) GROUP BY pregunta_id",
            array_map('intval', array_values($preguntaIds))
        );
        $datos = [];
        foreach ($filas as $f) {
            $datos[(int) $f['pregunta_id']] = ['jugadas' => (int) $f['jugadas'], 'aciertos' => (int) $f['aciertos']];
        }
        return $datos;
    }

    /** Ratio histórico del jugador: ['respondidas' => n, 'correctas' => n]. */
    public function totalesDe(int $usuarioId): array
    {
        $fila = $this->db->queryOne(
            'SELECT COUNT(*) AS respondidas, COALESCE(SUM(correcta), 0) AS correctas FROM respuesta WHERE usuario_id = ?',
            [$usuarioId]
        );
        return array_map('intval', $fila);
    }
}
