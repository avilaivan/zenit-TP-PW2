<?php

namespace app\service;

/**
 * Reglas de una pregunta bien armada. Las usan "Crear pregunta" (jugadores)
 * y el panel del Editor (alta, modificación y aprobación de preguntas).
 *
 *  - categoría que exista
 *  - enunciado de 10 a 255 caracteres
 *  - 6 respuestas de 1 a 150 caracteres, sin repetir, y una sola correcta
 */
final class PreguntaValidador
{
    public const MIN_ENUNCIADO = 10;
    public const MAX_ENUNCIADO = 255;
    public const MAX_OPCION = 150;

    /** Espacios de más afuera: "  Hola   mundo " → "Hola mundo". */
    public static function limpiar(string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
    }

    /**
     * @param int[]    $categoriasValidas ids de categorías existentes
     * @param string[] $opciones          textos ya limpios
     * @return string|null el primer error, o null si está todo bien
     */
    public static function validar(int $categoriaId, array $categoriasValidas, string $enunciado, array $opciones): ?string
    {
        if (!in_array($categoriaId, $categoriasValidas, true)) {
            return 'Elegí una categoría.';
        }
        $largo = mb_strlen($enunciado);
        if ($largo < self::MIN_ENUNCIADO || $largo > self::MAX_ENUNCIADO) {
            return 'La pregunta tiene que tener entre ' . self::MIN_ENUNCIADO . ' y ' . self::MAX_ENUNCIADO . ' caracteres.';
        }
        if (count($opciones) !== ReglasJuego::OPCIONES_POR_PREGUNTA) {
            return 'Tienen que ser ' . ReglasJuego::OPCIONES_POR_PREGUNTA . ' respuestas.';
        }
        $vistas = [];
        foreach ($opciones as $i => $opcion) {
            if ($opcion === '') {
                return 'Completá las ' . ReglasJuego::OPCIONES_POR_PREGUNTA . ' respuestas.';
            }
            if (mb_strlen($opcion) > self::MAX_OPCION) {
                return 'Cada respuesta puede tener hasta ' . self::MAX_OPCION . ' caracteres.';
            }
            $clave = mb_strtolower($opcion);
            if (isset($vistas[$clave])) {
                return 'Hay respuestas repetidas: "' . $opcion . '".';
            }
            $vistas[$clave] = true;
        }
        return null;
    }
}
