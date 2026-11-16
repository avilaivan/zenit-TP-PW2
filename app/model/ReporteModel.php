<?php

namespace app\model;

use MyDatabase;

/**
 * Reportes de preguntas hechos por los jugadores.
 */
class ReporteModel
{
    public function __construct(private MyDatabase $db)
    {
    }

    public function crear(int $preguntaId, int $usuarioId, string $motivo, ?string $detalle): void
    {
        $this->db->execute(
            'INSERT INTO reporte (pregunta_id, usuario_id, motivo, detalle) VALUES (?, ?, ?, ?)',
            [$preguntaId, $usuarioId, $motivo, $detalle]
        );
    }

    // ── Panel de administración ───────────────────────

    public const ESTADOS = ['pendiente', 'revisado', 'descartado'];

    /** Preguntas que tienen reportes en ese estado, la más reportada primero. */
    public function preguntasReportadas(string $estado): array
    {
        return $this->db->queryAll(
            'SELECT p.id, p.enunciado, p.activa, c.nombre AS categoria, c.slug, c.color,
                    (SELECT o.texto FROM opcion o WHERE o.pregunta_id = p.id AND o.es_correcta = 1 LIMIT 1) AS correcta,
                    COUNT(*) AS cantidad, MAX(r.creado) AS ultimo
             FROM reporte r
             JOIN pregunta p  ON p.id = r.pregunta_id
             JOIN categoria c ON c.id = p.categoria_id
             WHERE r.estado = ?
             GROUP BY p.id, p.enunciado, p.activa, c.nombre, c.slug, c.color
             ORDER BY cantidad DESC, ultimo DESC
             LIMIT 200',
            [$estado]
        );
    }

    /** Cada reporte (quién, motivo, comentario) de las preguntas dadas, en ese estado. */
    public function detalles(array $preguntaIds, string $estado): array
    {
        if ($preguntaIds === []) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($preguntaIds), '?'));
        return $this->db->queryAll(
            "SELECT r.pregunta_id, r.motivo, r.detalle, r.creado, u.nombre_usuario
             FROM reporte r
             JOIN usuario u ON u.id = r.usuario_id
             WHERE r.estado = ? AND r.pregunta_id IN ($marcas)
             ORDER BY r.creado DESC",
            array_merge([$estado], array_map('intval', $preguntaIds))
        );
    }

    /** Pasa todos los reportes pendientes de una pregunta a "revisado" o "descartado". */
    public function resolver(int $preguntaId, string $estado): int
    {
        return $this->db->execute(
            "UPDATE reporte SET estado = ? WHERE pregunta_id = ? AND estado = 'pendiente'",
            [$estado, $preguntaId]
        );
    }

    public function contarPendientes(): int
    {
        return (int) $this->db->queryOne("SELECT COUNT(DISTINCT pregunta_id) AS n FROM reporte WHERE estado = 'pendiente'")['n'];
    }
}
