<?php

namespace app\service;

use app\model\RankingModel;

/**
 * Arma el ranking MENSUAL listo para mostrar (cada mes es una temporada nueva), en tres niveles:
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
    public const MESES_HISTORIAL = 12; // temporadas anteriores que se pueden consultar
    private const MESES = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto',
                           'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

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
    public function armar(string $region, string $pais, ?array $usuario, string $mes = ''): array
    {
        [$desde, $hasta, $mes] = self::rangoMes($mes);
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
        foreach ($this->ranking->top($filtro, $desde, $hasta, self::CANTIDAD) as $i => $fila) {
            $jugadores[] = $this->fila($fila, $i + 1, $miId);
        }

        $nombreRegion = $region ? PaisService::REGIONES[$region]['nombre'] : null;
        return [
            'titulo' => $pais ?? $nombreRegion ?? 'Global',
            'alcance' => $pais !== null ? 'País' : ($region !== null ? 'Región' : 'Todos los países'),
            'bandera_pais' => $pais ? $this->paises->bandera($pais) : null,
            'global' => $filtro === null,
            'total' => $this->ranking->total($filtro, $desde, $hasta),
            'hay_jugadores' => $jugadores !== [],
            'jugadores' => $jugadores,
            'mis_clasificaciones' => $usuario ? $this->misClasificaciones($usuario, $desde, $hasta) : null,
            'mi_fila_fuera' => $this->miFilaFuera($usuario, $filtro, count($jugadores), $desde, $hasta),
            'temporada' => self::nombreMes($mes),
            'es_actual' => $mes === date('Y-m'),
            'meses' => self::opcionesMes($mes),
            'mes' => $mes,
            'consulta' => $this->consulta($mes, $region, $pais),
            'regiones' => $this->opcionesRegion($region),
            'region_elegida' => $nombreRegion ?? 'Todas las regiones',
            'paises' => $this->opcionesPais($region, $pais),
            'pais_elegido' => $pais ?? 'Todos los países',
            'region_clave' => $region ?? '',
        ];
    }

    /** Tu puesto en tu país, en tu región y en el mundo (null si todavía no rankeás). */
    private function misClasificaciones(array $usuario, string $desde, string $hasta): ?array
    {
        $global = $this->ranking->posicion($usuario, null, $desde, $hasta);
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
            'puesto_pais' => self::numero($this->ranking->posicion($usuario, [$usuario['pais']], $desde, $hasta)),
            'region' => $region ? strtoupper($region) : null,
            'region_nombre' => $region ? PaisService::REGIONES[$region]['nombre'] : null,
            'region_clave' => $region,
            'puesto_region' => $region ? self::numero($this->ranking->posicion($usuario, $this->paises->nombresDeRegion($region), $desde, $hasta)) : null,
            'puesto_global' => self::numero($global),
            'elo' => number_format($this->ranking->delMes((int) $usuario['id'], $desde, $hasta)['puntos_mes'] ?? 0, 0, ',', '.'),
        ];
    }

    /** Si el jugador logueado entra en este ranking pero no en el top, su fila va al final. */
    private function miFilaFuera(?array $usuario, ?array $filtro, int $mostrados, string $desde, string $hasta): ?array
    {
        if ($usuario === null) {
            return null;
        }
        $posicion = $this->ranking->posicion($usuario, $filtro, $desde, $hasta);
        if ($posicion === null || $posicion <= $mostrados) {
            return null;
        }
        return $this->fila($usuario + $this->ranking->delMes((int) $usuario['id'], $desde, $hasta), $posicion, (int) $usuario['id']);
    }

    /**
     * Lo que se muestra en el lobby y en el perfil: puntos del mes y puesto global del mes.
     * @return array{puntos: string, puesto: ?string, temporada: string}
     */
    public function temporadaDe(array $usuario): array
    {
        [$desde, $hasta, $mes] = self::rangoMes('');
        $delMes = $this->ranking->delMes((int) $usuario['id'], $desde, $hasta);
        return [
            'puntos' => number_format($delMes['puntos_mes'] ?? 0, 0, ',', '.'),
            'puesto' => self::numero($this->ranking->posicion($usuario, null, $desde, $hasta)),
            'temporada' => self::nombreMes($mes),
        ];
    }

    /** "2026-10" → [desde, hasta, "2026-10"]. Mes inválido o futuro → el actual. */
    private static function rangoMes(string $mes): array
    {
        $actual = date('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || $mes > $actual) {
            $mes = $actual;
        }
        $desde = $mes . '-01 00:00:00';
        $hasta = date('Y-m-01 00:00:00', strtotime($desde . ' +1 month'));
        return [$desde, $hasta, $mes];
    }

    private static function nombreMes(string $mes): string
    {
        [$anio, $m] = explode('-', $mes);
        return self::MESES[(int) $m] . ' ' . $anio;
    }

    /** Mes actual + los anteriores, para el selector de temporada. */
    private static function opcionesMes(string $elegido): array
    {
        $lista = [];
        for ($i = 0; $i < self::MESES_HISTORIAL; $i++) {
            $mes = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
            $lista[] = ['valor' => $mes, 'texto' => self::nombreMes($mes) . ($i === 0 ? ' (actual)' : ''),
                        'elegido' => $mes === $elegido];
        }
        return $lista;
    }

    /** Parámetros de la URL para que los selectores conserven el resto de los filtros. */
    private function consulta(string $mes, ?string $region, ?string $pais): array
    {
        $deMes = $mes !== date('Y-m') ? ['mes' => $mes] : [];
        return [
            'mes' => $deMes ? '&mes=' . $mes : '',
            'mes_primero' => $deMes ? '?mes=' . $mes : '',
        ];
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
        // El nivel (habilidad) sale de toda su historia; el ELO del ranking es el del mes.
        return ['elo' => number_format((int) ($fila['puntos_mes'] ?? 0), 0, ',', '.')] + $this->perfiles->resumen($fila) + [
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
