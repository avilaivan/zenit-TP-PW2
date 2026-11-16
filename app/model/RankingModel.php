<?php

namespace app\model;

use MyDatabase;

/**
 * Ranking de jugadores por puntos (el "elo" del perfil).
 *
 * Entran solo cuentas verificadas, con rol jugador, sin baneo y que jugaron al menos una pregunta.
 * Los admins pueden jugar pero NUNCA rankean (es un perfil privado del staff).
 * Desempate: más respuestas correctas y, si siguen iguales, el que se registró primero.
 * $paises = null → ranking global; ["Argentina"] → de un país; los países de una región → de esa región.
 */
class RankingModel
{
    private const BASE = "FROM usuario WHERE activo = 1 AND rol = 'jugador' AND baneado = 0 AND respondidas > 0";

    public function __construct(private MyDatabase $db)
    {
    }

    public function top(?array $paises, int $cantidad): array
    {
        [$filtro, $parametros] = self::filtroPaises($paises);
        $cantidad = max(1, min(200, $cantidad));
        return $this->db->queryAll(
            'SELECT id, nombre_usuario, nombre_completo, foto_perfil, pais, ciudad, puntos, respondidas, correctas,
                    partidas_jugadas, partidas_ganadas ' . self::BASE . $filtro . "
             ORDER BY puntos DESC, correctas DESC, id ASC
             LIMIT $cantidad",
            $parametros
        );
    }

    public function total(?array $paises): int
    {
        [$filtro, $parametros] = self::filtroPaises($paises);
        return (int) $this->db->queryOne('SELECT COUNT(*) AS n ' . self::BASE . $filtro, $parametros)['n'];
    }

    /** Posición del jugador en ese ranking (null si no entra: no jugó o no es jugador). */
    public function posicion(array $usuario, ?array $paises): ?int
    {
        if ((int) $usuario['activo'] !== 1 || $usuario['rol'] !== 'jugador' || (int) ($usuario['baneado'] ?? 0) === 1
            || (int) $usuario['respondidas'] === 0) {
            return null;
        }
        if ($paises !== null && !in_array($usuario['pais'], $paises, true)) {
            return null;
        }
        [$filtro, $parametros] = self::filtroPaises($paises);
        $puntos = (int) $usuario['puntos'];
        $correctas = (int) $usuario['correctas'];
        $adelante = $this->db->queryOne(
            'SELECT COUNT(*) AS n ' . self::BASE . $filtro . '
             AND (puntos > ? OR (puntos = ? AND correctas > ?) OR (puntos = ? AND correctas = ? AND id < ?))',
            array_merge($parametros, [$puntos, $puntos, $correctas, $puntos, $correctas, (int) $usuario['id']])
        );
        return (int) $adelante['n'] + 1;
    }

    /** Países que tienen jugadores en el ranking, con cuántos hay. */
    public function paises(): array
    {
        return $this->db->queryAll(
            'SELECT pais, COUNT(*) AS jugadores ' . self::BASE . ' GROUP BY pais ORDER BY jugadores DESC, pais ASC'
        );
    }

    private static function filtroPaises(?array $paises): array
    {
        if ($paises === null) {
            return ['', []];
        }
        if ($paises === []) {
            return [' AND 1 = 0', []];
        }
        return [' AND pais IN (' . implode(',', array_fill(0, count($paises), '?')) . ')', array_values($paises)];
    }
}
