<?php

namespace app\model;

use MyDatabase;

/**
 * Ranking de jugadores por puntos (el "elo" del perfil).
 *
 * Entran solo cuentas verificadas, con rol jugador y que jugaron al menos una pregunta.
 * Desempate: más respuestas correctas y, si siguen iguales, el que se registró primero.
 * $pais = null → ranking global (todos los países).
 */
class RankingModel
{
    private const BASE = "FROM usuario WHERE activo = 1 AND rol = 'jugador' AND respondidas > 0";

    public function __construct(private MyDatabase $db)
    {
    }

    public function top(?string $pais, int $cantidad): array
    {
        [$filtro, $parametros] = self::filtroPais($pais);
        $cantidad = max(1, min(200, $cantidad));
        return $this->db->queryAll(
            'SELECT id, nombre_usuario, nombre_completo, foto_perfil, pais, ciudad, puntos, respondidas, correctas,
                    partidas_jugadas, partidas_ganadas ' . self::BASE . $filtro . "
             ORDER BY puntos DESC, correctas DESC, id ASC
             LIMIT $cantidad",
            $parametros
        );
    }

    public function total(?string $pais): int
    {
        [$filtro, $parametros] = self::filtroPais($pais);
        return (int) $this->db->queryOne('SELECT COUNT(*) AS n ' . self::BASE . $filtro, $parametros)['n'];
    }

    /** Posición del jugador en ese ranking (null si no entra: no jugó o no es jugador). */
    public function posicion(array $usuario, ?string $pais): ?int
    {
        if ((int) $usuario['activo'] !== 1 || $usuario['rol'] !== 'jugador' || (int) $usuario['respondidas'] === 0) {
            return null;
        }
        if ($pais !== null && $usuario['pais'] !== $pais) {
            return null;
        }
        [$filtro, $parametros] = self::filtroPais($pais);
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

    private static function filtroPais(?string $pais): array
    {
        return $pais === null ? ['', []] : [' AND pais = ?', [$pais]];
    }
}
