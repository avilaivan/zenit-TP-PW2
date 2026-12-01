<?php

namespace app\controller;

use app\service\JuegoService;
use app\service\PerfilService;
use app\service\RankingService;
use MustacheRender;

/**
 * Lobby: un único botón grande de JUGAR sobre el fondo de categorías.
 * Es la puerta de entrada y se ve SIN iniciar sesión: el login se pide
 * recién al tocar JUGAR (o al entrar a Perfil, Ranking, etc.).
 */
class HomeController
{
    public function __construct(
        private MustacheRender $render,
        private PerfilService $perfiles,
        private JuegoService $juego,
        private RankingService $ranking,
        private ?array $logueado    // la cuenta logueada, ya validada en index.php (null = visitante)
    ) {
    }

    public function show(): void
    {
        $usuario = $this->logueado;
        $estado = $usuario ? $this->juego->estado((int) $usuario['id']) : null;

        $this->render->renderiza('home', [
            'nav_jugar' => true,
            'fondo_home' => true, // fondo con las categorías (el resto usa el espacio vacío)
            'jugador' => $usuario ? $this->perfiles->resumen($usuario) + [
                'temporada' => $this->ranking->temporadaDe($usuario), // puntos y puesto del mes
                'es_staff' => $usuario['rol'] !== 'jugador',
            ] : null,
            'historial' => $usuario ? $this->perfiles->historial((int) $usuario['id'], 5) : [],
            'visitante' => $usuario === null,
            'partida_en_curso' => $estado !== null && $estado['fase'] !== JuegoService::FASE_FIN,
        ]);
    }
}
