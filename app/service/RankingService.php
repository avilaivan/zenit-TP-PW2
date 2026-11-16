<?php

namespace app\service;

use app\model\RankingModel;

/**
 * Arma el ranking listo para mostrar: global (todos los países) o de un país.
 */
class RankingService
{
    public const CANTIDAD = 100; // jugadores que se listan

    public function __construct(
        private RankingModel $ranking,
        private PerfilService $perfiles,
        private PaisService $paises
    ) {
    }

    /**
     * @param string     $pais    "" = global; si no, nombre del país (se valida contra la lista oficial)
     * @param array|null $usuario el jugador logueado (para marcar su fila y mostrar su puesto)
     */
    public function armar(string $pais, ?array $usuario): array
    {
        $pais = $pais !== '' ? $this->paises->nombreValido($pais) : null;
        $filas = $this->ranking->top($pais, self::CANTIDAD);
        $miId = $usuario ? (int) $usuario['id'] : 0;

        $jugadores = [];
        foreach ($filas as $i => $fila) {
            $jugadores[] = $this->fila($fila, $i + 1, $miId);
        }

        $miPuesto = null;
        if ($usuario !== null) {
            $posicion = $this->ranking->posicion($usuario, $pais);
            if ($posicion !== null) {
                $miPuesto = $this->fila($usuario, $posicion, $miId);
                $miPuesto['fuera_del_top'] = $posicion > count($jugadores);
            }
        }

        return [
            'pais' => $pais,
            'bandera_pais' => $pais ? $this->paises->bandera($pais) : null,
            'global' => $pais === null,
            'total' => $this->ranking->total($pais),
            'hay_jugadores' => $jugadores !== [],
            'podio' => array_slice($jugadores, 0, 3),
            'jugadores' => $jugadores,
            'mi_puesto' => $miPuesto,
            'paises' => $this->paisesConJugadores($pais, $usuario),
        ];
    }

    /** Opciones del selector de país; el del jugador siempre aparece (aunque todavía no tenga a nadie). */
    private function paisesConJugadores(?string $elegido, ?array $usuario): array
    {
        $lista = [];
        foreach ($this->ranking->paises() as $fila) {
            $lista[$fila['pais']] = (int) $fila['jugadores'];
        }
        if ($usuario && !isset($lista[$usuario['pais']])) {
            $lista[$usuario['pais']] = 0;
        }
        if ($elegido && !isset($lista[$elegido])) {
            $lista[$elegido] = 0;
        }

        $opciones = [];
        foreach ($lista as $nombre => $cantidad) {
            $opciones[] = [
                'nombre' => $nombre,
                'jugadores' => $cantidad,
                'elegido' => $nombre === $elegido,
                'es_mio' => $usuario && $nombre === $usuario['pais'],
            ];
        }
        return $opciones;
    }

    private function fila(array $fila, int $posicion, int $miId): array
    {
        $resumen = $this->perfiles->resumen($fila);
        $respondidas = (int) $fila['respondidas'];
        return $resumen + [
            'posicion' => $posicion,
            'medalla' => $posicion <= 3 ? ['oro', 'plata', 'bronce'][$posicion - 1] : null,
            'puntos' => (int) $fila['puntos'],
            'acierto' => NivelService::porcentaje((int) $fila['correctas'], $respondidas),
            'partidas' => (int) $fila['partidas_jugadas'],
            'victorias' => (int) $fila['partidas_ganadas'],
            'soy_yo' => (int) $fila['id'] === $miId,
        ];
    }
}
