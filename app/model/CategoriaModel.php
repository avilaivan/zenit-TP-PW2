<?php

namespace app\model;

use app\service\MediaService;
use app\service\ReglasJuego;
use MyDatabase;

/**
 * Categorías de preguntas (el editor las da de alta, modifica y da de baja).
 * Nombre, emoji y color salen de la base; media/categorias/categorias.ini queda como respaldo del emoji.
 */
class CategoriaModel
{
    public function __construct(
        private MyDatabase $db,
        private MediaService $media
    ) {
    }

    /** Todas (incluso las dadas de baja): para el editor. */
    public function todas(): array
    {
        return $this->media->decorarCategorias($this->db->queryAll('SELECT * FROM categoria ORDER BY id'));
    }

    /** Solo las activas: para "Crear pregunta" de los jugadores. */
    public function activas(): array
    {
        return $this->media->decorarCategorias($this->db->queryAll('SELECT * FROM categoria WHERE activa = 1 ORDER BY id'));
    }

    /** Las que pueden salir en la ruleta: activas y con preguntas suficientes para una ronda. */
    public function paraJugar(): array
    {
        $minimo = (int) ReglasJuego::PREGUNTAS_POR_RONDA;
        return $this->media->decorarCategorias($this->db->queryAll(
            "SELECT c.* FROM categoria c
             WHERE c.activa = 1
               AND (SELECT COUNT(*) FROM pregunta p WHERE p.categoria_id = c.id AND p.activa = 1) >= $minimo
             ORDER BY c.id"
        ));
    }

    public function buscar(int $id): ?array
    {
        $categoria = $this->db->queryOne('SELECT * FROM categoria WHERE id = ?', [$id]);
        return $categoria ? $this->media->decorarCategoria($categoria) : null;
    }

    // ── ABM del editor ────────────────────────────────

    /** Todas con cuántas preguntas activas / dadas de baja tiene cada una. */
    public function conConteos(): array
    {
        return $this->media->decorarCategorias($this->db->queryAll(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM pregunta p WHERE p.categoria_id = c.id AND p.activa = 1) AS preguntas_activas,
                    (SELECT COUNT(*) FROM pregunta p WHERE p.categoria_id = c.id AND p.activa = 0) AS preguntas_baja
             FROM categoria c ORDER BY c.id'
        ));
    }

    public function existeNombre(string $nombre, int $excepto = 0): bool
    {
        return $this->db->queryOne('SELECT id FROM categoria WHERE nombre = ? AND id <> ?', [$nombre, $excepto]) !== null;
    }

    public function crear(string $nombre, string $emoji, string $color, string $descripcion): int
    {
        // La tabla no es AUTO_INCREMENT (los ids 1–8 son fijos): el próximo id es el mayor + 1.
        $id = (int) $this->db->queryOne('SELECT COALESCE(MAX(id), 0) + 1 AS id FROM categoria')['id'];
        $this->db->execute(
            'INSERT INTO categoria (id, slug, nombre, emoji, color, descripcion, activa) VALUES (?, ?, ?, ?, ?, ?, 1)',
            [$id, $this->slugLibre($nombre), $nombre, $emoji, $color, $descripcion]
        );
        return $id;
    }

    public function actualizar(int $id, string $nombre, string $emoji, string $color, string $descripcion): void
    {
        $this->db->execute(
            'UPDATE categoria SET nombre = ?, emoji = ?, color = ?, descripcion = ? WHERE id = ?',
            [$nombre, $emoji, $color, $descripcion, $id]
        );
    }

    public function cambiarActiva(int $id, bool $activa): void
    {
        $this->db->execute('UPDATE categoria SET activa = ? WHERE id = ?', [$activa ? 1 : 0, $id]);
    }

    /** "Cine y Series" → "cine-y-series" (si ya existe, "cine-y-series-2"). */
    private function slugLibre(string $nombre): string
    {
        $base = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-',
            strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
                            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n'])), '-'));
        $base = substr($base !== '' ? $base : 'categoria', 0, 25);
        $slug = $base;
        for ($n = 2; $this->db->queryOne('SELECT id FROM categoria WHERE slug = ?', [$slug]) !== null; $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }
}
