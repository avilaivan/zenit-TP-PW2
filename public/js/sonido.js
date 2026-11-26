/* ════════════════════════════════════════════════════════════
   ZENIT · Sonidos con botón de silencio (punto 7.2 de la grilla)

   - Los archivos y el volumen salen de media/sound/sonidos.json.
   - El botón 🔊/🔇 de la barra de arriba silencia todo; la elección
     se recuerda en este navegador (localStorage).
   - Uso desde otros scripts:  ZenitSonido.play('correcta')
   ════════════════════════════════════════════════════════════ */
(function () {
    'use strict';
    var CLAVE = 'zenit_silencio';
    var base = (document.body.dataset.base || '') + '/media/sound/';
    var config = { volumen: 0.6, sonidos: {} };
    var cache = {};

    function silenciado() {
        try { return localStorage.getItem(CLAVE) === '1'; } catch (e) { return false; }
    }

    function pintarBoton() {
        var boton = document.getElementById('btn-sonido');
        if (!boton) { return; }
        var mudo = silenciado();
        boton.setAttribute('aria-pressed', mudo ? 'true' : 'false');
        boton.setAttribute('aria-label', mudo ? 'Activar sonido' : 'Silenciar sonido');
        boton.title = mudo ? 'Sonido apagado' : 'Sonido encendido';
        boton.classList.toggle('sonido-apagado', mudo);
    }

    fetch(base + 'sonidos.json', { cache: 'no-cache' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (json) { if (json) { config = json; } })
        .catch(function () {});

    window.ZenitSonido = {
        play: function (nombre) {
            if (silenciado()) { return; }
            var archivo = config.sonidos && config.sonidos[nombre];
            if (!archivo) { return; }
            try {
                var audio = cache[nombre] || (cache[nombre] = new Audio(base + archivo));
                audio.volume = Math.max(0, Math.min(1, Number(config.volumen) || 0.6));
                audio.currentTime = 0;
                var p = audio.play();
                if (p && p.catch) { p.catch(function () {}); } // el navegador puede bloquearlo hasta el primer clic
            } catch (e) { /* sin sonido, el juego sigue igual */ }
        },
        alternar: function () {
            try { localStorage.setItem(CLAVE, silenciado() ? '0' : '1'); } catch (e) {}
            pintarBoton();
            if (!silenciado()) { window.ZenitSonido.play('navegacion'); }
        }
    };

    var boton = document.getElementById('btn-sonido');
    if (boton) { boton.addEventListener('click', window.ZenitSonido.alternar); }
    pintarBoton();
})();
