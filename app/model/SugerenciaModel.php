<?php

namespace app\model;

use MyDatabase;

/**
 * Preguntas propuestas por los jugadores ("Crear pregunta").
 * Se guardan aparte: recién entran al juego cuando un admin las aprueba.
 */
class SugerenciaModel
{
    public const ESTADOS = ['pendiente', 'aprobada', 'rechazada'];

    public function __construct(private MyDatabase $db)
    {
    }

    /** @param string[] $incorrectas exactamente 5 textos */
    public function crear(int $usuarioId, int $categoriaId, string $enunciado, string $correcta, array $incorrectas): int
    {
        $this->db->execute(
            'INSERT INTO pregunta_sugerida
                (usuario_id, categoria_id, enunciado, correcta, incorrecta_1, incorrecta_2, incorrecta_3, incorrecta_4, incorrecta_5)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array_merge([$usuarioId, $categoriaId, $enunciado, $correcta], array_values($incorrectas))
        );
        return $this->db->lastInsertId();
    }

    public function buscar(int $id): ?array
    {
        return $this->db->queryOne(
            'SELECT s.*, u.nombre_usuario, c.nombre AS categoria, c.slug, c.color
             FROM pregunta_sugerida s
             JOIN usuario u   ON u.id = s.usuario_id
             JOIN categoria c ON c.id = s.categoria_id
             WHERE s.id = ?',
            [$id]
        );
    }

    /** Las que mandó un jugador (para mostrarle cómo van). */
    public function deUsuario(int $usuarioId, int $cantidad = 20): array
    {
        $cantidad = max(1, min(50, $cantidad));
        return $this->db->queryAll(
            "SELECT s.id, s.enunciado, s.correcta, s.estado, s.creada, c.nombre AS categoria, c.slug, c.color
             FROM pregunta_sugerida s
             JOIN categoria c ON c.id = s.categoria_id
             WHERE s.usuario_id = ?
             ORDER BY s.id DESC
             LIMIT $cantidad",
            [$usuarioId]
        );
    }

    /** Para el panel del editor. $categoria = 0 → todas. */
    public function listar(string $estado, int $categoria): array
    {
        $sql = 'SELECT s.*, u.nombre_usuario, c.nombre AS categoria, c.slug, c.color
                FROM pregunta_sugerida s
                JOIN usuario u   ON u.id = s.usuario_id
                JOIN categoria c ON c.id = s.categoria_id
                WHERE s.estado = ?';
        $parametros = [$estado];
        if ($categoria > 0) {
            $sql .= ' AND s.categoria_id = ?';
            $parametros[] = $categoria;
        }
        $orden = $estado === 'pendiente' ? 's.id ASC' : 's.revisada DESC, s.id DESC'; // pendientes: la más vieja primero
        return $this->db->queryAll("$sql ORDER BY $orden LIMIT 200", $parametros);
    }

    /** Cuántas hay en ese estado, por categoría: [categoria_id => n]. */
    public function contarPorCategoria(string $estado): array
    {
        $filas = $this->db->queryAll(
            'SELECT categoria_id, COUNT(*) AS n FROM pregunta_sugerida WHERE estado = ? GROUP BY categoria_id',
            [$estado]
        );
        return array_column(array_map(fn($f) => ['id' => (int) $f['categoria_id'], 'n' => (int) $f['n']], $filas), 'n', 'id');
    }

    public function contarPendientesDe(int $usuarioId): int
    {
        return (int) $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM pregunta_sugerida WHERE usuario_id = ? AND estado = 'pendiente'",
            [$usuarioId]
        )['n'];
    }

    public function existePendiente(string $enunciado): bool
    {
        return $this->db->queryOne(
            "SELECT id FROM pregunta_sugerida WHERE enunciado = ? AND estado = 'pendiente'",
            [$enunciado]
        ) !== null;
    }

    public function marcar(int $id, string $estado, ?int $preguntaId = null): void
    {
        $this->db->execute(
            'UPDATE pregunta_sugerida SET estado = ?, pregunta_id = ?, revisada = ? WHERE id = ?',
            [$estado, $preguntaId, date('Y-m-d H:i:s'), $id]
        );
    }
}
