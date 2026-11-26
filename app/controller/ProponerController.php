<?php

namespace app\controller;

use app\model\CategoriaModel;
use app\model\PreguntaModel;
use app\model\SugerenciaModel;
use app\service\PreguntaValidador;
use MustacheRender;
use Redirect;
use Request;
use Session;

/**
 * "Crear pregunta": cualquier jugador propone una pregunta con sus 6 respuestas.
 * No entra al juego hasta que un editor la aprueba (Editor → Sugeridas).
 *
 *  GET  /proponer          → formulario + mis propuestas
 *  POST /proponer/enviar   → guarda la propuesta (pendiente)
 */
class ProponerController
{
    /** Máximo de propuestas esperando revisión por jugador (evita spam). */
    public const MAX_PENDIENTES = 10;

    public function __construct(
        private MustacheRender $render,
        private CategoriaModel $categorias,
        private PreguntaModel $preguntas,
        private SugerenciaModel $sugerencias
    ) {
    }

    public function show(): void
    {
        $usuarioId = Session::requerirLogin('Iniciá sesión o creá una cuenta para proponer preguntas.');
        $form = Session::get('proponer_form') ?? [];
        Session::borrar('proponer_form');
        $this->mostrar($usuarioId, $form);
    }

    public function enviar(): void
    {
        $usuarioId = Session::requerirLogin();
        Session::exigirFormulario('proponer');

        $categoriaId = (int) Request::post('categoria_id', 0);
        $enunciado = PreguntaValidador::limpiar(Request::texto('enunciado'));
        $correcta = PreguntaValidador::limpiar(Request::texto('correcta'));
        $incorrectas = [];
        for ($i = 1; $i <= 5; $i++) {
            $incorrectas[] = PreguntaValidador::limpiar(Request::texto("incorrecta_$i"));
        }

        $error = PreguntaValidador::validar(
            $categoriaId,
            array_map('intval', array_column($this->categorias->activas(), 'id')),
            $enunciado,
            array_merge([$correcta], $incorrectas)
        );
        if ($error === null && $this->sugerencias->contarPendientesDe($usuarioId) >= self::MAX_PENDIENTES) {
            $error = 'Ya tenés ' . self::MAX_PENDIENTES . ' propuestas esperando revisión. Esperá a que las revisemos.';
        }
        if ($error === null && ($this->preguntas->existeEnunciado($enunciado) || $this->sugerencias->existePendiente($enunciado))) {
            $error = 'Esa pregunta ya existe o ya fue propuesta.';
        }

        if ($error !== null) {
            Session::flash('error', $error);
            // Se devuelve lo que escribió para que no tenga que cargar todo de nuevo.
            Session::set('proponer_form', compact('categoriaId', 'enunciado', 'correcta') + [
                'incorrectas' => $incorrectas,
            ]);
            Redirect::to('proponer');
        }

        $this->sugerencias->crear($usuarioId, $categoriaId, $enunciado, $correcta, $incorrectas);
        Session::flash('ok', '¡Gracias! Tu pregunta quedó enviada. La vamos a revisar antes de sumarla al juego.');
        Redirect::to('proponer');
    }

    private function mostrar(int $usuarioId, array $form): void
    {
        $elegida = (int) ($form['categoriaId'] ?? 0);
        $todas = $this->categorias->activas();
        $categorias = array_map(fn($c) => $c + ['elegida' => (int) $c['id'] === $elegida], $todas);
        $emojis = array_column($todas, 'emoji', 'slug');

        $incorrectas = [];
        for ($i = 1; $i <= 5; $i++) {
            $incorrectas[] = ['numero' => $i, 'texto' => $form['incorrectas'][$i - 1] ?? ''];
        }

        $mias = array_map(fn($s) => $s + [
            'emoji' => $emojis[$s['slug']] ?? '❔',
            'pendiente' => $s['estado'] === 'pendiente',
            'aprobada' => $s['estado'] === 'aprobada',
            'rechazada' => $s['estado'] === 'rechazada',
            'fecha' => date('d/m/Y', strtotime($s['creada'])),
        ], $this->sugerencias->deUsuario($usuarioId));

        $this->render->renderiza('proponer', [
            'nav_proponer' => true,
            'categorias' => $categorias,
            'enunciado' => $form['enunciado'] ?? '',
            'correcta' => $form['correcta'] ?? '',
            'incorrectas' => $incorrectas,
            'mias' => $mias,
            'pendientes' => $this->sugerencias->contarPendientesDe($usuarioId),
            'max_pendientes' => self::MAX_PENDIENTES,
        ]);
    }
}
