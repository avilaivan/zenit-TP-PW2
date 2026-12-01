<?php

namespace app\controller;

use app\service\RankingService;
use MustacheRender;
use Request;

/**
 * Ranking por puntos. Se puede ver sin cuenta.
 *
 *  /ranking                         → global (todos los países)
 *  /ranking?region=sa               → una región (Sudamérica)
 *  /ranking?pais=Argentina          → un país
 *  …&mes=2026-10                    → una temporada (mes) anterior; sin "mes" es el mes actual
 */
class RankingController
{
    public function __construct(
        private MustacheRender $render,
        private RankingService $ranking,
        private ?array $logueado    // la cuenta logueada, ya validada en index.php (null = visitante)
    ) {
    }

    public function show(): void
    {
        $usuario = $this->logueado;
        $pais = trim((string) Request::get('pais', ''));
        $region = trim((string) Request::get('region', ''));

        $this->render->renderiza('ranking', [
            'nav_ranking' => true,
            'ranking' => $this->ranking->armar($region, $pais, $usuario, trim((string) Request::get('mes', ''))),
        ]);
    }
}
