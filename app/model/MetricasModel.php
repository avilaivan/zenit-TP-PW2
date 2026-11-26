<?php

namespace app\model;

use MyDatabase;

/**
 * Consultas de los reportes del ADMIN (indicadores, gráficos y tablas).
 * Todas reciben el período como [$desde, $hasta] (fechas 'Y-m-d H:i:s'; null = sin límite).
 *
 * Se cuentan SOLO jugadores (rol 'jugador'): el staff (editor y admin) no entra en las métricas.
 */
class MetricasModel
{
    public function __construct(private MyDatabase $db)
    {
    }

    /** Indicadores generales de la plataforma en el período. */
    public function indicadores(?string $desde, ?string $hasta): array
    {
        [$fu, $pu] = self::rango('u.creado', $desde, $hasta);
        [$fp, $pp] = self::rango('p.creada', $desde, $hasta);
        [$fq, $pq] = self::rango('q.creada', $desde, $hasta);
        [$fr, $pr] = self::rango('r.creada', $desde, $hasta);

        $uno = fn(string $sql, array $par = []) => (int) ($this->db->queryOne($sql, $par)['n'] ?? 0);
        $respuestas = $this->db->queryOne(
            "SELECT COUNT(*) AS n, COALESCE(SUM(r.correcta), 0) AS bien
             FROM respuesta r JOIN usuario u ON u.id = r.usuario_id WHERE u.rol = 'jugador' $fr",
            $pr
        );
        return [
            'jugadores_total' => $uno("SELECT COUNT(*) AS n FROM usuario u WHERE u.rol = 'jugador' AND u.activo = 1"),
            'jugadores_activos' => $uno(
                "SELECT COUNT(DISTINCT p.usuario_id) AS n FROM partida p JOIN usuario u ON u.id = p.usuario_id
                 WHERE u.rol = 'jugador' $fp", $pp),
            'usuarios_nuevos' => $uno("SELECT COUNT(*) AS n FROM usuario u WHERE u.rol = 'jugador' $fu", $pu),
            'partidas' => $uno(
                "SELECT COUNT(*) AS n FROM partida p JOIN usuario u ON u.id = p.usuario_id
                 WHERE u.rol = 'jugador' AND p.resultado <> 'en_curso' $fp", $pp),
            'preguntas_activas' => $uno('SELECT COUNT(*) AS n FROM pregunta q WHERE q.activa = 1'),
            'preguntas_creadas' => $uno("SELECT COUNT(*) AS n FROM pregunta q WHERE 1 = 1 $fq", $pq),
            'respuestas' => (int) $respuestas['n'],
            'respuestas_correctas' => (int) $respuestas['bien'],
        ];
    }

    /** % de preguntas respondidas correctamente por cada jugador (en el período). */
    public function aciertoPorUsuario(?string $desde, ?string $hasta, int $limite = 50): array
    {
        [$fr, $pr] = self::rango('r.creada', $desde, $hasta);
        $limite = max(1, min(500, $limite));
        return $this->db->queryAll(
            "SELECT u.nombre_usuario, u.pais, COUNT(*) AS respondidas, SUM(r.correcta) AS correctas
             FROM respuesta r JOIN usuario u ON u.id = r.usuario_id
             WHERE u.rol = 'jugador' $fr
             GROUP BY u.id, u.nombre_usuario, u.pais
             ORDER BY respondidas DESC, correctas DESC
             LIMIT $limite",
            $pr
        );
    }

    /**
     * Jugadores para la demografía: con período, los que JUGARON en ese período;
     * sin período ("Todo"), todos los jugadores registrados.
     */
    private function poblacion(?string $desde, ?string $hasta): array
    {
        if ($desde === null && $hasta === null) {
            return ["u.rol = 'jugador' AND u.activo = 1", []];
        }
        [$fp, $pp] = self::rango('p.creada', $desde, $hasta);
        return ["u.rol = 'jugador' AND u.activo = 1 AND u.id IN (SELECT p.usuario_id FROM partida p WHERE 1 = 1 $fp)", $pp];
    }

    public function porPais(?string $desde, ?string $hasta): array
    {
        [$where, $par] = $this->poblacion($desde, $hasta);
        return $this->db->queryAll("SELECT u.pais AS etiqueta, COUNT(*) AS n FROM usuario u WHERE $where
                                    GROUP BY u.pais ORDER BY n DESC, u.pais ASC", $par);
    }

    public function porSexo(?string $desde, ?string $hasta): array
    {
        [$where, $par] = $this->poblacion($desde, $hasta);
        return $this->db->queryAll("SELECT u.sexo AS etiqueta, COUNT(*) AS n FROM usuario u WHERE $where
                                    GROUP BY u.sexo ORDER BY n DESC", $par);
    }

    /** Grupos de edad: menores (< 18), medio (18 a 64) y jubilados (65 o más). */
    public function porEdad(?string $desde, ?string $hasta, int $anioActual): array
    {
        [$where, $par] = $this->poblacion($desde, $hasta);
        return $this->db->queryAll(
            "SELECT CASE WHEN ? - u.anio_nacimiento < 18 THEN 'menores'
                         WHEN ? - u.anio_nacimiento >= 65 THEN 'jubilados'
                         ELSE 'medio' END AS etiqueta,
                    COUNT(*) AS n
             FROM usuario u WHERE $where
             GROUP BY etiqueta",
            array_merge([$anioActual, $anioActual], $par)
        );
    }

    /** Partidas jugadas por día dentro del período (para el gráfico de evolución). */
    public function partidasPorDia(?string $desde, ?string $hasta): array
    {
        [$fp, $pp] = self::rango('p.creada', $desde, $hasta);
        return $this->db->queryAll(
            "SELECT DATE(p.creada) AS dia, COUNT(*) AS n
             FROM partida p JOIN usuario u ON u.id = p.usuario_id
             WHERE u.rol = 'jugador' AND p.resultado <> 'en_curso' $fp
             GROUP BY DATE(p.creada) ORDER BY dia",
            $pp
        );
    }

    private static function rango(string $columna, ?string $desde, ?string $hasta): array
    {
        $sql = '';
        $par = [];
        if ($desde !== null) {
            $sql .= " AND $columna >= ?";
            $par[] = $desde;
        }
        if ($hasta !== null) {
            $sql .= " AND $columna < ?";
            $par[] = $hasta;
        }
        return [$sql, $par];
    }
}
