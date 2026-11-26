<?php

namespace app\model;

use MyDatabase;

/**
 * Ranking MENSUAL (temporadas): cada mes empieza de cero.
 *
 * Los puntos de un jugador en el ranking son la suma de los puntos de las partidas que
 * jugó ESE mes (tabla partida). No se borra nada: al cambiar el mes, la suma del mes nuevo
 * arranca en 0 para todos y los meses anteriores quedan como historial de temporadas.
 * Así el ranking se mueve de verdad (punto 2.4 de la grilla) y no ganan siempre los mismos.
 *
 * Entran solo jugadores (rol 'jugador') verificados, sin baneo y que jugaron en ese mes.
 * Desempate: más respuestas correctas en el mes y, si siguen iguales, el que se registró primero.
 *
 * $paises: null = global; ["Argentina"] = un país; los países de una región = esa región.
 * $desde / $hasta: inicio del mes y del mes siguiente ('Y-m-d H:i:s').
 */
class RankingModel
{
    public function __construct(private MyDatabase $db)
    {
    }

    public function top(?array $paises, string $desde, string $hasta, int $cantidad): array
    {
        [$sql, $parametros] = $this->base($paises, $desde, $hasta);
        $cantidad = max(1, min(200, $cantidad));
        return $this->db->queryAll(
            "SELECT u.id, u.nombre_usuario, u.nombre_completo, u.foto_perfil, u.pais, u.ciudad, u.puntos, u.respondidas, u.correctas,
                    m.puntos_mes, m.correctas_mes
             $sql
             ORDER BY m.puntos_mes DESC, m.correctas_mes DESC, u.id ASC
             LIMIT $cantidad",
            $parametros
        );
    }

    public function total(?array $paises, string $desde, string $hasta): int
    {
        [$sql, $parametros] = $this->base($paises, $desde, $hasta);
        return (int) $this->db->queryOne("SELECT COUNT(*) AS n $sql", $parametros)['n'];
    }

    /** Puntos y correctas del jugador en el mes (null si no jugó ese mes). */
    public function delMes(int $usuarioId, string $desde, string $hasta): ?array
    {
        $fila = $this->db->queryOne(
            'SELECT COALESCE(SUM(puntos), 0) AS puntos_mes, COALESCE(SUM(correctas), 0) AS correctas_mes, COUNT(*) AS partidas
             FROM partida WHERE usuario_id = ? AND creada >= ? AND creada < ?',
            [$usuarioId, $desde, $hasta]
        );
        return (int) $fila['partidas'] > 0 ? array_map('intval', $fila) : null;
    }

    /** Posición del jugador en ese ranking (null si no entra: no jugó ese mes o no es jugador). */
    public function posicion(array $usuario, ?array $paises, string $desde, string $hasta): ?int
    {
        if ((int) $usuario['activo'] !== 1 || $usuario['rol'] !== 'jugador' || (int) ($usuario['baneado'] ?? 0) === 1) {
            return null;
        }
        if ($paises !== null && !in_array($usuario['pais'], $paises, true)) {
            return null;
        }
        $mio = $this->delMes((int) $usuario['id'], $desde, $hasta);
        if ($mio === null) {
            return null;
        }
        [$sql, $parametros] = $this->base($paises, $desde, $hasta);
        // "(? + 0)": compara como número aunque el parámetro llegue como texto
        $p = $mio['puntos_mes'];
        $c = $mio['correctas_mes'];
        $adelante = $this->db->queryOne(
            "SELECT COUNT(*) AS n $sql
             AND (m.puntos_mes > (? + 0) OR (m.puntos_mes = (? + 0) AND m.correctas_mes > (? + 0))
                  OR (m.puntos_mes = (? + 0) AND m.correctas_mes = (? + 0) AND u.id < ?))",
            array_merge($parametros, [$p, $p, $c, $p, $c, (int) $usuario['id']])
        );
        return (int) $adelante['n'] + 1;
    }

    /** FROM … WHERE común: jugadores + sus puntos del mes (un renglón por jugador, nunca repetidos). */
    private function base(?array $paises, string $desde, string $hasta): array
    {
        $sql = "FROM usuario u
                JOIN (SELECT usuario_id, SUM(puntos) AS puntos_mes, SUM(correctas) AS correctas_mes
                      FROM partida WHERE creada >= ? AND creada < ?
                      GROUP BY usuario_id) m ON m.usuario_id = u.id
                WHERE u.activo = 1 AND u.rol = 'jugador' AND u.baneado = 0";
        $parametros = [$desde, $hasta];
        if ($paises !== null) {
            if ($paises === []) {
                $sql .= ' AND 1 = 0';
            } else {
                $sql .= ' AND u.pais IN (' . implode(',', array_fill(0, count($paises), '?')) . ')';
                $parametros = array_merge($parametros, array_values($paises));
            }
        }
        return [$sql, $parametros];
    }
}
