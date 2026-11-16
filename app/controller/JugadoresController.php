<?php

namespace app\controller;

use app\model\UsuarioModel;
use app\service\NivelService;
use app\service\PerfilService;
use MustacheRender;
use Request;
use Session;

/**
 * Buscador de perfiles. Se busca SOLO por nombre de usuario (es único):
 * escribís el principio ("val") y aparecen los jugadores que empiezan así.
 * No hay amigos: tocás un resultado y ves su perfil y sus estadísticas.
 *
 *  GET /jugadores?u=texto
 *
 * Nunca aparecen admins (perfil privado), cuentas baneadas ni sin verificar.
 */
class JugadoresController
{
    private const MIN_LETRAS = 2;

    public function __construct(
        private MustacheRender $render,
        private UsuarioModel $usuarios,
        private PerfilService $perfiles
    ) {
    }

    public function show(): void
    {
        // Solo los caracteres válidos de un nombre de usuario (letras, números, punto y guion bajo)
        $texto = substr(preg_replace('/[^A-Za-z0-9_.]/', '', (string) Request::get('u', '')), 0, 20);
        $buscando = strlen($texto) >= self::MIN_LETRAS;
        $miId = Session::usuarioId();

        $resultados = [];
        if ($buscando) {
            foreach ($this->usuarios->buscarJugadores($texto) as $u) {
                $resultados[] = $this->perfiles->resumen($u) + [
                    'acierto' => NivelService::porcentaje((int) $u['correctas'], (int) $u['respondidas']),
                    'partidas' => (int) $u['partidas_jugadas'],
                    'soy_yo' => (int) $u['id'] === $miId,
                ];
            }
        }

        $this->render->renderiza('jugadores', [
            'nav_jugadores' => true,
            'texto' => $texto,
            'buscando' => $buscando,
            'corto' => $texto !== '' && !$buscando,
            'resultados' => $resultados,
            'min_letras' => self::MIN_LETRAS,
        ]);
    }
}
