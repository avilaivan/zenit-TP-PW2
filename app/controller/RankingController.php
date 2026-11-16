<?php

namespace app\controller;

use app\model\UsuarioModel;
use app\service\RankingService;
use MustacheRender;
use Request;
use Session;

/**
 * Ranking por puntos. Se puede ver sin cuenta.
 *
 *  /ranking                         → global (todos los países)
 *  /ranking?region=sa               → una región (Sudamérica)
 *  /ranking?pais=Argentina          → un país
 */
class RankingController
{
    public function __construct(
        private MustacheRender $render,
        private RankingService $ranking,
        private UsuarioModel $usuarios
    ) {
    }

    public function show(): void
    {
        $id = Session::usuarioId();
        $usuario = $id !== null ? $this->usuarios->buscarPorId($id) : null;
        $pais = trim((string) Request::get('pais', ''));
        $region = trim((string) Request::get('region', ''));

        $this->render->renderiza('ranking', [
            'nav_ranking' => true,
            'ranking' => $this->ranking->armar($region, $pais, $usuario),
        ]);
    }
}
