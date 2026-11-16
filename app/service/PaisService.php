<?php

namespace app\service;

/**
 * Lista de países (public/data/paises.json, la misma que usa el autocompletado)
 * y su bandera.
 *
 * Las banderas se muestran como imagen (flagcdn.com) porque Windows no
 * dibuja los emojis de banderas; el emoji queda como texto alternativo.
 */
class PaisService
{
    private ?array $paises = null;

    /** Regiones del ranking (como los servidores de los juegos online) y los países de cada una. */
    public const REGIONES = [
        'sa' => ['nombre' => 'Sudamérica', 'paises' => 'ar bo br cl co ec gy py pe sr uy ve'],
        'na' => ['nombre' => 'Norte y Centroamérica', 'paises' => 'ag bs bb bz ca cr cu dm sv us gd gt ht hn jm mx ni pa pr do kn vc lc tt'],
        'eu' => ['nombre' => 'Europa', 'paises' => 'al de ad am at az by be ba bg cy hr dk sk si es ee fi fr ge gr hu ie is it xk lv li lt lu mk mt md mc me no nl pl pt gb cz ro ru sm rs se ch tr ua va'],
        'as' => ['nombre' => 'Asia y Medio Oriente', 'paises' => 'af sa bd bh bn bt kh qa cn kp kr ae ph in id iq ir il jp jo kz kg kw la lb my mv mn mm np om pk ps sg sy lk th tw tj tl tm uz vn ye'],
        'af' => ['nombre' => 'África', 'paises' => 'ao dz bj bw bf bi cv cm td km cg ci eg er sz et ga gm gh gn gq gw ke ls lr ly mg mw ml ma mu mr mz na ne ng cf cd rw st sn sc sl so za sd ss tz tg tn ug dj zm zw'],
        'oc' => ['nombre' => 'Oceanía', 'paises' => 'au fj mh sb ki fm nr nz pw pg ws to tv vu'],
    ];


    /** Devuelve el nombre oficial de la lista ("argentina" → "Argentina") o null si no existe. */
    public function nombreValido(string $nombre): ?string
    {
        $pais = $this->buscar($nombre);
        return $pais['nombre'] ?? null;
    }

    /** ['codigo' => 'ar', 'emoji' => '🇦🇷', 'imagen' => 'https://flagcdn.com/…'] o null. */
    public function bandera(string $nombre): ?array
    {
        $pais = $this->buscar($nombre);
        if ($pais === null) {
            return null;
        }
        $codigo = $pais['codigo'];
        return [
            'codigo' => $codigo,
            'emoji' => self::emoji($codigo),
            'imagen' => "https://flagcdn.com/w40/$codigo.png",
        ];
    }

    /** "ar" → 🇦🇷 (cada letra se convierte en un "indicador regional" Unicode). */
    public static function emoji(string $codigo): string
    {
        $emoji = '';
        foreach (str_split(strtoupper($codigo)) as $letra) {
            $emoji .= mb_chr(0x1F1E6 + ord($letra) - ord('A'), 'UTF-8');
        }
        return $emoji;
    }

    /** Código de región ("sa") de un país, o null. */
    public function region(string $nombrePais): ?string
    {
        $pais = $this->buscar($nombrePais);
        if ($pais === null) {
            return null;
        }
        foreach (self::REGIONES as $clave => $region) {
            if (in_array($pais['codigo'], explode(' ', $region['paises']), true)) {
                return $clave;
            }
        }
        return null;
    }

    /** Nombres oficiales de los países de una región (para filtrar el ranking). */
    public function nombresDeRegion(string $region): array
    {
        $codigos = explode(' ', self::REGIONES[$region]['paises'] ?? '');
        return array_values(array_map(
            fn($p) => $p['nombre'],
            array_filter($this->lista(), fn($p) => in_array($p['codigo'], $codigos, true))
        ));
    }

    /** Todos los países (ordenados por nombre), opcionalmente solo los de una región. */
    public function todos(?string $region = null): array
    {
        $codigos = $region !== null ? explode(' ', self::REGIONES[$region]['paises'] ?? '') : null;
        $lista = array_filter($this->lista(), fn($p) => $codigos === null || in_array($p['codigo'], $codigos, true));
        usort($lista, fn($a, $b) => strcmp(self::normalizar($a['nombre']), self::normalizar($b['nombre'])));
        return array_values($lista);
    }

    // ── Privados ──────────────────────────────────────

    private function buscar(string $nombre): ?array
    {
        $clave = self::normalizar($nombre);
        foreach ($this->lista() as $pais) {
            if (self::normalizar($pais['nombre']) === $clave) {
                return $pais;
            }
        }
        return null;
    }

    private function lista(): array
    {
        if ($this->paises === null) {
            $archivo = dirname(__DIR__, 2) . '/public/data/paises.json';
            $this->paises = json_decode((string) file_get_contents($archivo), true) ?: [];
        }
        return $this->paises;
    }

    /** "  Perú " → "peru" (sin acentos ni mayúsculas, para comparar). */
    private static function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }
}
