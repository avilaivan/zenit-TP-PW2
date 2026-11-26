<?php

namespace app\model;

use MyDatabase;

/**
 * Historial de partidas individuales.
 */
class PartidaModel
{
    public function __construct(private MyDatabase $db)
    {
    }

    public function crear(int $usuarioId): int
    {
        $this->db->execute('INSERT INTO partida (usuario_id) VALUES (?)', [$usuarioId]);
        return $this->db->lastInsertId();
    }

    /**
     * Suma al instante lo que pasa en la partida (puntos, respondidas, correctas).
     * Así el ranking del mes está siempre al día, aunque la partida siga en curso.
     */
    public function sumar(int $id, int $puntos, int $respondidas = 0, int $correctas = 0): void
    {
        $this->db->execute(
            'UPDATE partida SET puntos = puntos + ?, respondidas = respondidas + ?, correctas = correctas + ? WHERE id = ?',
            [$puntos, $respondidas, $correctas, $id]
        );
    }

    /** ¿Sigue en curso? (si el jugador empezó otra en otra pestaña/dispositivo, esta ya se cerró). */
    public function sigueEnCurso(int $id): bool
    {
        return $this->db->queryOne("SELECT id FROM partida WHERE id = ? AND resultado = 'en_curso'", [$id]) !== null;
    }

    /**
     * Una sola partida en curso por jugador: al empezar una nueva, cualquier otra
     * que haya quedado abierta (otra pestaña, otro navegador) se da por perdida.
     * @return int cuántas se cerraron
     */
    public function cerrarAbiertas(int $usuarioId): int
    {
        return $this->db->execute(
            "UPDATE partida SET resultado = 'derrota', terminada = ? WHERE usuario_id = ? AND resultado = 'en_curso'",
            [date('Y-m-d H:i:s'), $usuarioId]
        );
    }

    public function cerrar(int $id, string $resultado, int $puntos, string $letras, int $respondidas, int $correctas): void
    {
        $this->db->execute(
            'UPDATE partida
             SET resultado = ?, puntos = ?, letras = ?, respondidas = ?, correctas = ?, terminada = ?
             WHERE id = ?',
            [$resultado, $puntos, $letras, $respondidas, $correctas, date('Y-m-d H:i:s'), $id]
        );
    }

    /** Últimas partidas terminadas (para el perfil). */
    public function ultimas(int $usuarioId, int $cantidad = 5): array
    {
        $cantidad = max(1, min(20, $cantidad)); // LIMIT no acepta parámetros en todas las versiones
        return $this->db->queryAll(
            "SELECT * FROM partida WHERE usuario_id = ? AND resultado <> 'en_curso'
             ORDER BY id DESC LIMIT $cantidad",
            [$usuarioId]
        );
    }

    /** Para el Panel: ['terminadas' => n, 'victorias' => n]. */
    public function totales(): array
    {
        $fila = $this->db->queryOne(
            "SELECT COUNT(*) AS terminadas, COALESCE(SUM(resultado = 'victoria'), 0) AS victorias
             FROM partida WHERE resultado <> 'en_curso'"
        );
        return array_map('intval', $fila);
    }
}
