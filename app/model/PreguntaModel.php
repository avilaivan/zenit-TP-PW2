<?php

namespace app\model;

use MyDatabase;

/**
 * Preguntas y sus opciones.
 */
class PreguntaModel
{
    public function __construct(private MyDatabase $db)
    {
    }

    /** Ids de las preguntas activas de una categoría. */
    public function idsPorCategoria(int $categoriaId): array
    {
        $filas = $this->db->queryAll(
            'SELECT id FROM pregunta WHERE categoria_id = ? AND activa = 1',
            [$categoriaId]
        );
        return array_map(fn($fila) => (int) $fila['id'], $filas);
    }

    /**
     * Pregunta completa con sus opciones (incluye cuál es la correcta).
     * ¡Esto NO se manda tal cual al navegador! El servicio de juego lo filtra.
     */
    public function buscarConOpciones(int $id): ?array
    {
        $pregunta = $this->db->queryOne(
            'SELECT id, enunciado, categoria_id, activa FROM pregunta WHERE id = ?',
            [$id]
        );
        if ($pregunta === null) {
            return null;
        }

        $pregunta['opciones'] = $this->db->queryAll(
            'SELECT id, texto, es_correcta FROM opcion WHERE pregunta_id = ? ORDER BY id',
            [$id]
        );
        return $pregunta;
    }

    // ════════════════════════════════════════════════
    //  Panel de administración
    // ════════════════════════════════════════════════

    /** Órdenes permitidos del listado (nunca se pega texto del usuario en el ORDER BY). */
    public const ORDENES = [
        'id' => 'p.id ASC',
        'jugadas' => 'jugadas DESC, p.id ASC',
        'dificiles' => 'CASE WHEN jugadas = 0 THEN 1 ELSE 0 END, (aciertos * 1.0 / CASE WHEN jugadas = 0 THEN 1 ELSE jugadas END) ASC, jugadas DESC',
        'reportes' => 'reportes DESC, p.id ASC',
        'nuevas' => 'p.id DESC',
    ];

    /**
     * Preguntas con sus números: veces jugada, aciertos, reportes pendientes y la respuesta correcta.
     * @param array $f ['categoria' => int|0, 'estado' => 'todas'|'activas'|'inactivas', 'buscar' => string, 'orden' => clave de ORDENES]
     */
    public function listar(array $f, int $limite, int $desde): array
    {
        [$where, $parametros] = self::filtros($f);
        $orden = self::ORDENES[$f['orden'] ?? 'id'] ?? self::ORDENES['id'];
        return $this->db->queryAll(
            "SELECT * FROM (
                SELECT p.id, p.enunciado, p.activa, p.categoria_id,
                       c.nombre AS categoria, c.slug, c.color,
                       (SELECT o.texto FROM opcion o WHERE o.pregunta_id = p.id AND o.es_correcta = 1 LIMIT 1) AS correcta,
                       (SELECT COUNT(*) FROM respuesta r WHERE r.pregunta_id = p.id) AS jugadas,
                       (SELECT COALESCE(SUM(r.correcta), 0) FROM respuesta r WHERE r.pregunta_id = p.id) AS aciertos,
                       (SELECT COUNT(*) FROM reporte rp WHERE rp.pregunta_id = p.id AND rp.estado = 'pendiente') AS reportes
                FROM pregunta p
                JOIN categoria c ON c.id = p.categoria_id
                $where
             ) p
             ORDER BY $orden
             LIMIT $limite OFFSET $desde",
            $parametros
        );
    }

    public function contarListado(array $f): int
    {
        [$where, $parametros] = self::filtros($f);
        return (int) $this->db->queryOne("SELECT COUNT(*) AS n FROM pregunta p $where", $parametros)['n'];
    }

    /** ['activas' => n, 'inactivas' => n] */
    public function contarPorEstado(): array
    {
        $fila = $this->db->queryOne('SELECT SUM(activa = 1) AS activas, SUM(activa = 0) AS inactivas FROM pregunta');
        return array_map('intval', $fila ?? []);
    }

    public function existeEnunciado(string $enunciado, int $excepto = 0): bool
    {
        return $this->db->queryOne(
            'SELECT id FROM pregunta WHERE enunciado = ? AND id <> ?',
            [$enunciado, $excepto]
        ) !== null;
    }

    /**
     * Crea una pregunta nueva (activa) con sus opciones.
     * @param string[] $opciones textos de las opciones
     * @param int $correcta índice (0..n-1) de la opción correcta
     */
    public function crear(int $categoriaId, string $enunciado, array $opciones, int $correcta): int
    {
        $this->db->execute('INSERT INTO pregunta (categoria_id, enunciado, activa) VALUES (?, ?, 1)', [$categoriaId, $enunciado]);
        $id = $this->db->lastInsertId();
        foreach (array_values($opciones) as $i => $texto) {
            $this->db->execute(
                'INSERT INTO opcion (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)',
                [$id, $texto, $i === $correcta ? 1 : 0]
            );
        }
        return $id;
    }

    /**
     * Edita una pregunta existente. Las opciones se actualizan EN SU LUGAR (mismo id),
     * así una partida que justo tiene esa pregunta en pantalla no se rompe.
     * @param array<int,string> $opciones id de opción => texto
     */
    public function actualizar(int $id, int $categoriaId, string $enunciado, array $opciones, int $idCorrecta): void
    {
        $this->db->execute('UPDATE pregunta SET categoria_id = ?, enunciado = ? WHERE id = ?', [$categoriaId, $enunciado, $id]);
        foreach ($opciones as $opcionId => $texto) {
            $this->db->execute(
                'UPDATE opcion SET texto = ?, es_correcta = ? WHERE id = ? AND pregunta_id = ?',
                [$texto, (int) $opcionId === $idCorrecta ? 1 : 0, (int) $opcionId, $id]
            );
        }
    }

    public function cambiarActiva(int $id, bool $activa): void
    {
        $this->db->execute('UPDATE pregunta SET activa = ? WHERE id = ?', [$activa ? 1 : 0, $id]);
    }

    private static function filtros(array $f): array
    {
        $condiciones = [];
        $parametros = [];
        if (!empty($f['categoria'])) {
            $condiciones[] = 'p.categoria_id = ?';
            $parametros[] = (int) $f['categoria'];
        }
        if (($f['estado'] ?? '') === 'activas') {
            $condiciones[] = 'p.activa = 1';
        } elseif (($f['estado'] ?? '') === 'inactivas') {
            $condiciones[] = 'p.activa = 0';
        }
        if (($f['buscar'] ?? '') !== '') {
            if (ctype_digit($f['buscar'])) {
                $condiciones[] = 'p.id = ?';
                $parametros[] = (int) $f['buscar'];
            } else {
                $condiciones[] = 'p.enunciado LIKE ?';
                $parametros[] = '%' . addcslashes($f['buscar'], '%_\\') . '%';
            }
        }
        return [$condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '', $parametros];
    }
}
