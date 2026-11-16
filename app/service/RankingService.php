<?php

namespace app\service;

use app\model\RankingModel;

/**
 * Arma el ranking listo para mostrar, en tres niveles (como FACEIT):
 *
 *   Global  → todos los jugadores del mundo
 *   Región  → Sudamérica, Norte y Centroamérica, Europa, Asia, África u Oceanía
 *   País    → un solo país (se elige de la lista completa de países)
 *
 * Arriba muestra "Tus clasificaciones": tu puesto en tu país, en tu región y en el mundo.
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
     * @param string     $region  "" = todas; si no, clave de PaisService::REGIONES ("sa", "eu"…)
     * @param string     $pais    "" = todos; si no, nombre del país (se valida contra la lista oficial)
     * @param array|null $usuario el jugador logueado (para marcar su fila y mostrar sus puestos)
     */
    public function armar(string $region, string $pais, ?array $usuario): array
    {
        $pais = $pais !== '' ? $this->paises->nombreValido($pais) : null;
        $region = isset(PaisService::REGIONES[$region]) ? $region : null;
        if ($pais !== null) {
            $region = $this->paises->region($pais); // el país manda: su región queda elegida
        }

        $filtro = match (true) {
            $pais !== null => [$pais],
            $region !== null => $this->paises->nombresDeRegion($region),
            default => null,
        };

        $miId = $usuario ? (int) $usuario['id'] : 0;
        $jugadores = [];
        foreach ($this->ranking->top($filtro, self::CANTIDAD) as $i => $fila) {
            $jugadores[] = $this->fila($fila, $i + 1, $miId);
        }

        $nombreRegion = $region ? PaisService::REGIONES[$region]['nombre'] : null;
        return [
            'titulo' => $pais ?? $nombreRegion ?? 'Global',
            'alcance' => $pais !== null ? 'País' : ($region !== null ? 'Región' : 'Todos los países'),
            'bandera_pais' => $pais ? $this->paises->bandera($pais) : null,
            'global' => $filtro === null,
            'total' => $this->ranking->total($filtro),
            'hay_jugadores' => $jugadores !== [],
            'jugadores' => $jugadores,
            'mis_clasificaciones' => $usuario ? $this->misClasificaciones($usuario) : null,
            'mi_fila_fuera' => $this->miFilaFuera($usuario, $filtro, count($jugadores)),
            'regiones' => $this->opcionesRegion($region),
            'region_elegida' => $nombreRegion ?? 'Todas las regiones',
            'paises' => $this->opcionesPais($region, $pais),
            'pais_elegido' => $pais ?? 'Todos los países',
            'region_clave' => $region ?? '',
        ];
    }

    /** Tu puesto en tu país, en tu región y en el mundo (null si todavía no rankeás). */
    private function misClasificaciones(array $usuario): ?array
    {
        $global = $this->ranking->posicion($usuario, null);
        if ($global === null) {
            return null;
        }
        $region = $this->paises->region($usuario['pais']);
        $bandera = $this->paises->bandera($usuario['pais']);
        return [
            'codigo_pais' => $bandera ? strtoupper($bandera['codigo']) : '',
            'nivel' => $this->perfiles->resumen($usuario)['nivel'], // "Habilidad": nivel 1–Z
            'pais' => $usuario['pais'],
            'bandera' => $bandera,
            'puesto_pais' => self::numero($this->ranking->posicion($usuario, [$usuario['pais']])),
            'region' => $region ? strtoupper($region) : null,
            'region_nombre' => $region ? PaisService::REGIONES[$region]['nombre'] : null,
            'region_clave' => $region,
            'puesto_region' => $region ? self::numero($this->ranking->posicion($usuario, $this->paises->nombresDeRegion($region))) : null,
            'puesto_global' => self::numero($global),
            'elo' => number_format((int) $usuario['puntos'], 0, ',', '.'),
        ];
    }

    /** Si el jugador logueado entra en este ranking pero no en el top, su fila va al final. */
    private function miFilaFuera(?array $usuario, ?array $filtro, int $mostrados): ?array
    {
        if ($usuario === null) {
            return null;
        }
        $posicion = $this->ranking->posicion($usuario, $filtro);
        return $posicion !== null && $posicion > $mostrados ? $this->fila($usuario, $posicion, (int) $usuario['id']) : null;
    }

    private function opcionesRegion(?string $elegida): array
    {
        $lista = [['clave' => '', 'nombre' => 'Todas las regiones', 'sigla' => '🌎', 'elegida' => $elegida === null]];
        foreach (PaisService::REGIONES as $clave => $region) {
            $lista[] = ['clave' => $clave, 'nombre' => $region['nombre'], 'sigla' => strtoupper($clave),
                        'elegida' => $clave === $elegida];
        }
        return $lista;
    }

    /** TODOS los países (o los de la región elegida), para buscar el tuyo con scroll o escribiendo. */
    private function opcionesPais(?string $region, ?string $elegido): array
    {
        $lista = [];
        foreach ($this->paises->todos($region) as $p) {
            $lista[] = [
                'nombre' => $p['nombre'],
                'imagen' => "https://flagcdn.com/w40/{$p['codigo']}.png",
                'elegido' => $p['nombre'] === $elegido,
            ];
        }
        return $lista;
    }

    private function fila(array $fila, int $posicion, int $miId): array
    {
        return $this->perfiles->resumen($fila) + [
            'posicion' => $posicion,
            'medalla' => $posicion <= 3 ? ['oro', 'plata', 'bronce'][$posicion - 1] : null,
            'soy_yo' => (int) $fila['id'] === $miId,
        ];
    }

    private static function numero(?int $n): ?string
    {
        return $n === null ? null : number_format($n, 0, ',', '.');
    }
}
