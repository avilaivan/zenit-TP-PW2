<?php

namespace app\controller;

use MustacheRender;
use Redirect;
use Session;

/**
 * Pantalla que ve una cuenta baneada (al iniciar sesión o si la banean mientras juega).
 * No puede hacer nada hasta que un admin la desbanee desde el Panel.
 */
class SuspendidaController
{
    public function __construct(private MustacheRender $render)
    {
    }

    public function show(): void
    {
        $suspension = Session::get('suspension');
        if (!is_array($suspension)) {
            Redirect::to('');
        }
        $this->render->renderiza('suspendida', ['pantalla_auth' => true, 'suspension' => $suspension]);
    }
}
