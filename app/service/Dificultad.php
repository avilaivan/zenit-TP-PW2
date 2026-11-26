<?php

namespace app\service;

/**
 * Dificultad dinámica (punto 3.6 de la grilla).
 *
 * PREGUNTA: se calcula con su % histórico de aciertos (tabla respuesta):
 *   más de 70 % → fácil · menos de 30 % → difícil · en el medio → media.
 *   Con menos de MIN_RESPUESTAS respuestas todavía no hay datos: se toma como media.
 *
 * JUGADOR: con su ratio de respuestas correctas se elige qué dificultad le toca:
 *   acierta mucho (más de 70 %) → difíciles · acierta poco (menos de 30 %) → fáciles · si no → medias.
 *   Con menos de MIN_RESPUESTAS respondidas arranca en media.
 */
final class Dificultad
{
    public const FACIL = 'facil';
    public const MEDIA = 'media';
    public const DIFICIL = 'dificil';

    public const NOMBRES = [self::FACIL => 'Fácil', self::MEDIA => 'Media', self::DIFICIL => 'Difícil'];

    public const MIN_RESPUESTAS = 5;
    public const UMBRAL_FACIL = 0.70;
    public const UMBRAL_DIFICIL = 0.30;

    public static function dePregunta(int $jugadas, int $aciertos): string
    {
        return self::segun($jugadas, $aciertos, self::FACIL, self::DIFICIL);
    }

    /** La dificultad que le corresponde al jugador según cuánto acierta. */
    public static function paraJugador(int $respondidas, int $correctas): string
    {
        return self::segun($respondidas, $correctas, self::DIFICIL, self::FACIL);
    }

    private static function segun(int $total, int $bien, string $siAlto, string $siBajo): string
    {
        if ($total < self::MIN_RESPUESTAS) {
            return self::MEDIA;
        }
        $ratio = $bien / $total;
        return $ratio > self::UMBRAL_FACIL ? $siAlto : ($ratio < self::UMBRAL_DIFICIL ? $siBajo : self::MEDIA);
    }
}
