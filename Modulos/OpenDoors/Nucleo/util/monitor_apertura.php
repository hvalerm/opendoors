<script>
    (function () {
        var form = document.getElementById('formAbrir');
        var btn = document.getElementById('btnAbrir');
        var aviso = document.getElementById('estadoError');
        var textoAviso = aviso.querySelector('[data-mensaje-estado]') || aviso;
        var timer = null;
        var controller = null;
        var enviando = false;
        var ventana = window;
        var confirmacion = document.getElementById('confirmacionApertura');
        var frameConfirmacion = document.getElementById('confirmacionAperturaFrame');
        var cargaConfirmacion = document.getElementById('confirmacionCargando');
        var errorApertura = document.getElementById('errorApertura');
        var esperandoConfirmacion = false;
        try {
            if (window.top.document) ventana = window.top;
        } catch (error) {
            if (error.name !== 'SecurityError') throw error;
        }

        function visible() {
            return !document.hidden && ventana.document.hasFocus();
        }

        function mostrar(valido, mensaje, comprobando) {
            btn.disabled = !valido;
            textoAviso.textContent = mensaje;
            aviso.hidden = !mensaje;
            if (aviso.hasAttribute('data-color-estado')) {
                aviso.classList.toggle('error', !valido);
                aviso.classList.toggle('comprobando', !!comprobando);
            }
        }

        function detener() {
            clearInterval(timer);
            timer = null;
            if (controller) controller.abort();
            controller = null;
            btn.disabled = true;
        }

        function cerrarConfirmacion() {
            esperandoConfirmacion = false;
            confirmacion.hidden = true;
            frameConfirmacion.src = 'about:blank';
            form.removeAttribute('target');
            enviando = false;
            btn.textContent = 'Abrir puerta';
            iniciar();
        }

        function mostrarErrorApertura(mensaje) {
            errorApertura.textContent = mensaje || 'No se pudo completar la apertura. Inténtalo nuevamente.';
            errorApertura.hidden = false;
            cerrarConfirmacion();
        }

        if (confirmacion && frameConfirmacion && cargaConfirmacion && errorApertura) {
            frameConfirmacion.addEventListener('load', function () {
                if (!esperandoConfirmacion) return;
                var mensaje = '';
                try {
                    var documento = frameConfirmacion.contentDocument;
                    if (documento && documento.getElementById('estado')) {
                        cargaConfirmacion.hidden = true;
                        frameConfirmacion.hidden = false;
                        esperandoConfirmacion = false;
                        return;
                    }
                    var avisoError = documento && documento.querySelector('.aviso.error');
                    mensaje = avisoError ? avisoError.textContent.trim()
                        : (documento && documento.body ? documento.body.innerText.trim() : '');
                } catch (error) {
                    mensaje = 'No se pudo cargar la verificación de apertura.';
                }
                mostrarErrorApertura(mensaje);
            });

            window.addEventListener('message', function (event) {
                if (event.origin !== window.location.origin
                    || event.source !== frameConfirmacion.contentWindow
                    || !event.data
                    || event.data.type !== 'opendoors:cerrarDialogo') return;
                errorApertura.hidden = true;
                cerrarConfirmacion();
            });
        }

        async function consultar() {
            if (!visible() || controller || enviando) return;
            var actual = new AbortController();
            controller = actual;
            var plazo = setTimeout(function () { actual.abort(); }, 5000);
            try {
                var datos = new URLSearchParams({ accion: form.dataset.accionEstado });
                var token = form.querySelector('[name="token"]');
                if (token) datos.set('token', token.value);
                var empresa = form.querySelector('[name="empresa"]');
                if (empresa) datos.set('empresa', empresa.value);
                var res = await fetch(window.location.href, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: datos,
                    cache: 'no-store',
                    signal: actual.signal
                });
                var estado = await res.json();
                if (res.status === 403 && estado.error === 'modulo_deshabilitado') {
                    detener();
                    window.location.reload();
                    return;
                }
                if (!res.ok) throw new Error('No se pudo consultar el estado.');
                if (!actual.signal.aborted && visible() && !enviando) {
                    mostrar(estado.valido === true, estado.mensaje || '');
                }
            } catch (error) {
                if (visible() && !enviando && controller === actual) {
                    mostrar(false, 'No se pudo verificar la disponibilidad. Revisa tu conexión e inténtalo nuevamente.');
                }
            } finally {
                clearTimeout(plazo);
                if (controller === actual) controller = null;
            }
        }

        function iniciar() {
            if (!visible() || timer !== null || enviando) return;
            mostrar(false, 'Comprobando disponibilidad...', true);
            consultar();
            timer = setInterval(consultar, 1500);
        }

        document.addEventListener('visibilitychange', function () {
            if (!visible()) detener();
            else iniciar();
        });
        ventana.addEventListener('blur', function () {
            setTimeout(function () { if (!visible()) detener(); }, 0);
        });
        ventana.addEventListener('focus', iniciar);
        window.addEventListener('pagehide', detener);
        window.addEventListener('pageshow', function () {
            enviando = false;
            iniciar();
        });
        form.addEventListener('submit', function () {
            enviando = true;
            detener();
            btn.textContent = 'Abriendo puerta...';
            if (confirmacion && frameConfirmacion && cargaConfirmacion && errorApertura) {
                esperandoConfirmacion = true;
                form.target = frameConfirmacion.name;
                errorApertura.hidden = true;
                confirmacion.hidden = false;
                cargaConfirmacion.hidden = false;
                frameConfirmacion.hidden = true;
                confirmacion.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        });
        iniciar();
    })();
</script>
