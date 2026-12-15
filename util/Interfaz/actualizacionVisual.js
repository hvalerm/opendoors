(function () {
    'use strict';

    window.iniciarActualizacionVisual = function (opciones) {
        var generacion = 0;
        var temporizador = null;
        var peticion = null;
        var activa = false;
        var suspendida = false;
        var bloqueada = false;
        var estadoDenegado = null;
        var agotada = false;
        var intentos = 0;

        function visible() {
            if (suspendida || document.hidden) return false;
            var vista = window;
            try {
                while (vista.frameElement) {
                    var marco = vista.frameElement;
                    var padre = marco.ownerDocument.defaultView;
                    if (marco.ownerDocument.hidden || !marco.isConnected) return false;
                    for (var elemento = marco; elemento; elemento = elemento.parentElement) {
                        var estilo = padre.getComputedStyle(elemento);
                        if (estilo.display === 'none' || estilo.visibility === 'hidden'
                            || estilo.visibility === 'collapse') return false;
                    }
                    vista = padre;
                }
            } catch (error) {
                if (error.name !== 'SecurityError') throw error;
            }
            return true;
        }

        function programar(demora) {
            clearTimeout(temporizador);
            temporizador = setTimeout(consultar, demora);
        }

        function reiniciarAlRegresar() {
            if (bloqueada) {
                bloqueada = false;
                estadoDenegado = null;
            }
            if (agotada) {
                agotada = false;
                intentos = 0;
            }
        }

        async function consultar() {
            temporizador = null;
            if (!activa || bloqueada || peticion) return;
            var ciclo = generacion;
            var actual = new AbortController();
            peticion = actual;
            var limite = setTimeout(function () { actual.abort(); }, 10000);
            try {
                var respuesta = await fetch(opciones.url, {
                    cache: 'no-store', redirect: 'error', signal: actual.signal
                });
                if (ciclo !== generacion || !activa) return;
                if (actual.signal.aborted) throw new Error('Tiempo de espera agotado');
                if (respuesta.status === 401 || respuesta.status === 403) {
                    bloqueada = true;
                    estadoDenegado = respuesta.status;
                    opciones.alDenegar(respuesta.status);
                    return;
                }
                if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
                var datos = await respuesta.json();
                if (ciclo !== generacion || !activa) return;
                if (actual.signal.aborted) throw new Error('Tiempo de espera agotado');
                opciones.alRecibir(datos);
                intentos = 0;
                programar(1000);
            } catch (error) {
                if (ciclo !== generacion || !activa) return;
                intentos++;
                agotada = intentos >= 5;
                opciones.alFallar(agotada);
                var espera = intentos < 5
                    ? 500
                    : Math.min(1000 * (2 ** Math.min(intentos - 5, 4)), 15000);
                programar(espera);
            } finally {
                clearTimeout(limite);
                if (peticion === actual) peticion = null;
                if (ciclo !== generacion && activa && !bloqueada && temporizador === null) {
                    programar(Math.floor(Math.random() * 501));
                }
            }
        }

        function actualizarVisibilidad() {
            var ahoraVisible = visible();
            if (!ahoraVisible && activa) {
                activa = false;
                generacion++;
                clearTimeout(temporizador);
                temporizador = null;
                if (peticion) peticion.abort();
                opciones.alPausar();
                if (bloqueada) opciones.alDenegar(estadoDenegado);
                else if (agotada) opciones.alFallar(true);
                else intentos = 0;
            } else if (ahoraVisible && !activa) {
                activa = true;
                reiniciarAlRegresar();
                if (!bloqueada && !agotada && !peticion) programar(Math.floor(Math.random() * 501));
            }
        }

        function reanudarDesdeEvento() {
            if (!visible()) {
                actualizarVisibilidad();
                return;
            }
            if (!activa) {
                actualizarVisibilidad();
                return;
            }
            reiniciarAlRegresar();
            if (!bloqueada && !peticion && temporizador === null) {
                programar(Math.floor(Math.random() * 501));
            }
        }

        document.addEventListener('visibilitychange', reanudarDesdeEvento);
        window.addEventListener('pagehide', function () {
            suspendida = true;
            actualizarVisibilidad();
        });
        window.addEventListener('pageshow', function () {
            suspendida = false;
            reanudarDesdeEvento();
        });
        try {
            var vista = window;
            while (vista.frameElement) {
                var marco = vista.frameElement;
                var padre = marco.ownerDocument.defaultView;
                new MutationObserver(actualizarVisibilidad).observe(marco.ownerDocument.documentElement, {
                    attributes: true, attributeFilter: ['class', 'style', 'hidden'], childList: true, subtree: true
                });
                padre.addEventListener('resize', actualizarVisibilidad);
                vista = padre;
            }
        } catch (error) {
            if (error.name !== 'SecurityError') throw error;
        }

        activa = visible();
        if (activa) programar(1000);
        else opciones.alPausar();

        return function reintentar() {
            if (bloqueada || peticion) return;
            agotada = false;
            intentos = 0;
            if (activa) programar(0);
        };
    };
})();
