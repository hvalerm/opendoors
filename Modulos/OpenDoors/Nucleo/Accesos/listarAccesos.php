<?php
require_once __DIR__ . '/../../../../util/Seguridad/verificar.php';
require_once __DIR__ . '/../util/db.php';
require_once __DIR__ . '/../util/vigencia_accesos.php';
require_once __DIR__ . '/../util/listado_accesos.php';
require_once __DIR__ . '/../../../../util/Seguridad/modulos.php';
requerirSesion();
$empresaOpenDoors = empresaOpenDoors();

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$embed = isset($_GET['embed']);
$accesos = [];
$locales = [];
$error = '';
$resultado = ['total' => 0, 'pagina' => 1, 'paginas' => 1];
try {
    $filtros = parametrosListadoAccesos($_GET);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    exit($e->getMessage());
}

// Solo accesos de la empresa de la cuenta con sesión iniciada
try {
    $resultado = consultarListadoAccesos(getOpenDoorsPDO(), (int) $empresaOpenDoors['id_empresa'],
        $empresaOpenDoors['nombre_empresa'], $filtros, true);
    $accesos = $resultado['accesos'];
    $stmt = getOpenDoorsPDO()->prepare(
        'SELECT l.idLocal, l.nombreLocal, l.direccionLocal
         FROM v_od_locales l
         WHERE l.idEmpresa = ? AND l.visible = 1
         ORDER BY l.nombreLocal, l.direccionLocal, l.idLocal'
    );
    $stmt->execute([(int) $empresaOpenDoors['id_empresa']]);
    $locales = $stmt->fetchAll();
} catch (PDOException | LogicException $e) {
    error_log('Error en listarAccesos: ' . $e->getMessage());
    http_response_code(503);
    $accesos = [];
    $error = 'No se pudieron cargar los accesos.';
}

$si = fn($v) => $v ? 'Sí' : 'No';
$retorno = array_filter($filtros, static fn(string $valor): bool => $valor !== '');
$hayFiltros = array_filter($retorno, static fn(string $valor, string $clave): bool => $clave !== 'pagina', ARRAY_FILTER_USE_BOTH);
$retorno['pagina'] = (string) $resultado['pagina'];
$parametrosLista = $retorno;
if ($embed) $parametrosLista['embed'] = '1';
if (isset($_GET['empresa'])) $parametrosLista['empresa'] = (string) $empresaOpenDoors['id_empresa'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Listar accesos | Administrar Alojamiento</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background: <?= $embed ? '#fff' : '#f2f5f7' ?>; color: #1b2a35; padding: 24px; }
        .panel { max-width: 1200px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { font-size: 1.4rem; margin-bottom: 18px; }
        .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 8px; }
        .filtros label { display: block; font-size: .8rem; color: #6b7a86; margin-bottom: 4px; }
        .filtros input, .filtros select { width: 100%; padding: 9px 10px; border: 1px solid #cfd8de; border-radius: 8px; font: inherit; background: #fff; }
        .filtros input:focus, .filtros select:focus { outline: 2px solid #3a8fb7; border-color: transparent; }
        .combo-local { position: relative; }
        .combo-local input { padding-right: 32px; }
        .combo-local input::placeholder { color: #1b2a35; opacity: 1; }
        .combo-flecha { position: absolute; top: 0; right: 0; width: 32px; height: 100%; border: 0; background: transparent; cursor: pointer; color: #1b2a35; }
        .combo-flecha span { display: inline-block; width: 7px; height: 7px; border-right: 2px solid currentColor; border-bottom: 2px solid currentColor; transform: rotate(45deg) translateY(-2px); }
        .combo-menu { position: absolute; top: 100%; left: 0; right: 0; z-index: 2; background: #fff; border: 1px solid #cfd8de; border-radius: 0 0 8px 8px; box-shadow: 0 4px 8px rgba(0,0,0,.12); }
        .combo-opciones { list-style: none; max-height: 220px; overflow-y: auto; }
        .combo-opciones li { padding: 9px 10px; cursor: pointer; overflow-wrap: anywhere; }
        .combo-opciones li:hover, .combo-opciones li[data-activa="1"] { background: #e6f2f8; }
        .combo-opciones li[aria-selected="true"] { font-weight: 600; }
        .combo-sin-resultados { padding: 9px 10px; color: #6b7a86; }
        .contador { font-size: .85rem; color: #6b7a86; margin: 10px 0 14px; }
        .instruccion { color: #52616b; margin-bottom: 12px; }
        .tabla { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e1e8ec; white-space: nowrap; }
        th { color: #6b7a86; font-weight: 600; background: #f7f9fa; }
        .fila { cursor: pointer; }
        .fila:hover { background: #f2f7fa; }
        .enlace-id { color: #2c5364; font-weight: 600; text-decoration: none; }
        .vacio { text-align: center; color: #6b7a86; padding: 20px 0; }
        .si { color: #1e8e3e; font-weight: 700; }
        .no { color: #c0392b; font-weight: 700; }
        .paginacion { display: flex; gap: 12px; align-items: center; margin-top: 16px; }
        .paginacion a, .buscar { padding: 8px 14px; background: #3a8fb7; color: #fff; border: 0; border-radius: 6px; text-decoration: none; cursor: pointer; }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
    <section class="panel">
        <h1>Listar accesos</h1>

        <?php if ($error): ?>
            <p class="vacio"><?= $h($error) ?></p>
        <?php else: ?>
            <form method="get" id="formFiltros">
            <?php if ($embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
            <?php if (isset($_GET['empresa'])): ?><input type="hidden" name="empresa" value="<?= (int) $empresaOpenDoors['id_empresa'] ?>"><?php endif; ?>
            <input type="hidden" name="f_local_id" id="f-local-id" value="<?= $h($filtros['f_local_id']) ?>">
            <div class="filtros">
                <div><label for="f-id">ID acceso</label><input type="search" id="f-id" name="f_id" value="<?= $h($filtros['f_id']) ?>" autocomplete="off"></div>
                <div><label for="f-desde">Activo desde (a partir de)</label><input type="date" id="f-desde" name="f_desde" value="<?= $h($filtros['f_desde']) ?>"></div>
                <div><label for="f-hasta">Activo hasta (hasta)</label><input type="date" id="f-hasta" name="f_hasta" value="<?= $h($filtros['f_hasta']) ?>"></div>
                <div>
                    <label for="f-local">Local</label>
                    <div class="combo-local" id="combo-local">
                        <input type="text" id="f-local" name="f_local" value="<?= $h($filtros['f_local']) ?>" placeholder="Todos" autocomplete="off"
                            role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="opciones-local">
                        <button type="button" class="combo-flecha" id="abrir-locales" aria-label="Mostrar u ocultar locales" tabindex="-1"><span aria-hidden="true"></span></button>
                        <div class="combo-menu" id="menu-locales" hidden>
                            <ul class="combo-opciones" id="opciones-local" role="listbox" aria-label="Locales">
                                <li role="option" id="op-local-todos" data-local-id="" aria-selected="true">Todos</li>
                                <?php foreach ($locales as $local): ?>
                                    <li role="option" id="op-local-<?= (int) $local['idLocal'] ?>" data-local-id="<?= (int) $local['idLocal'] ?>" aria-selected="false"><?= $h($local['nombreLocal'] . ' - ' . $local['direccionLocal']) ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="combo-sin-resultados" id="sin-locales" role="status" hidden>Ningún local coincide.</div>
                        </div>
                    </div>
                </div>
                <div><label for="f-empresa">Empresa</label><input type="search" id="f-empresa" name="f_empresa" value="<?= $h($filtros['f_empresa']) ?>" autocomplete="off"></div>
                <div><label for="f-ejecutado">Ejecutado</label>
                    <select id="f-ejecutado" name="f_ejecutado"><option value="">Todos</option><?php foreach (['Sí', 'No'] as $opcion): ?><option<?= $filtros['f_ejecutado'] === $opcion ? ' selected' : '' ?>><?= $opcion ?></option><?php endforeach; ?></select></div>
                <div><label for="f-habilitado">Habilitado</label>
                    <select id="f-habilitado" name="f_habilitado"><option value="">Todos</option><?php foreach (['Sí', 'No'] as $opcion): ?><option<?= $filtros['f_habilitado'] === $opcion ? ' selected' : '' ?>><?= $opcion ?></option><?php endforeach; ?></select></div>
                <div><label for="f-enrango">¿Se puede usar?</label>
                    <select id="f-enrango" name="f_enrango"><option value="">Todos</option><?php foreach (['Sí', 'No'] as $opcion): ?><option<?= $filtros['f_enrango'] === $opcion ? ' selected' : '' ?>><?= $opcion ?></option><?php endforeach; ?></select></div>
            </div>
            <button type="submit" class="buscar">Buscar</button>
            </form>
            <p class="contador" id="contador" aria-live="polite"><?= $resultado['total'] ?> acceso(s) encontrado(s)</p>
            <?php if (!$accesos): ?><p class="vacio" id="sinResultados"><?= $hayFiltros ? 'Ningún acceso coincide con los filtros.' : 'Tu empresa no tiene accesos registrados.' ?></p><?php else: ?>
            <p class="instruccion">Seleccione un acceso para editarlo</p>
            <div class="tabla">
                <table>
                    <thead>
                        <tr><th>ID</th><th>Activo desde</th><th>Activo hasta</th><th>Local</th><th>Empresa</th><th>Ejecutado</th><th>Habilitado</th><th>¿Se puede usar?</th></tr>
                    </thead>
                    <tbody id="cuerpo">
                        <?php foreach ($accesos as $a): $zona = $a['zonaHoraria']; ?>
                            <?php $urlDetalle = urlListadoAccesos(urlEmpresaOpenDoors('vetanaDelAcceso?id=' . (int) $a['id_acceso'] . ($embed ? '&embed=1' : ''), (int) $empresaOpenDoors['id_empresa']), $retorno); ?>
                            <tr class="fila" data-href="<?= $h($urlDetalle) ?>" data-local-id="<?= (int) $a['id_local'] ?>" data-desde="<?= $h(mostrarFechaAcceso($a['activo_desde'], $zona, 'Y-m-d')) ?>" data-hasta="<?= $h(mostrarFechaAcceso($a['activo_hasta'], $zona, 'Y-m-d')) ?>">
                                <td><a class="enlace-id" href="<?= $h($urlDetalle) ?>"><?= (int) $a['id_acceso'] ?></a></td>
                                <td><?= $h(mostrarFechaAcceso($a['activo_desde'], $zona, 'd/m/Y H:i | \U\T\C P')) ?></td>
                                <td><?= $h(mostrarFechaAcceso($a['activo_hasta'], $zona, 'd/m/Y H:i | \U\T\C P')) ?></td>
                                <td data-busqueda="<?= $h($a['nombre_local'] . ' - ' . $a['direccion_local']) ?>"><?= $h($a['nombre_local']) ?></td>
                                <td><?= $h($a['nombre_empresa']) ?></td>
                                <td><?= $si($a['ejecutado']) ?></td>
                                <td><?= $si($a['habilitado']) ?></td>
                                <td class="<?= $a['en_rango'] ? 'si' : 'no' ?>"><?= $si($a['en_rango']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <?php if ($resultado['paginas'] > 1): ?>
            <nav class="paginacion" aria-label="Páginas de accesos">
                <?php if ($resultado['pagina'] > 1): ?><a href="<?= $h(urlListadoAccesos('listarAccesos', array_merge($parametrosLista, ['pagina' => $resultado['pagina'] - 1]))) ?>">Anterior</a><?php endif; ?>
                <span>Página <?= $resultado['pagina'] ?> de <?= $resultado['paginas'] ?></span>
                <?php if ($resultado['pagina'] < $resultado['paginas']): ?><a href="<?= $h(urlListadoAccesos('listarAccesos', array_merge($parametrosLista, ['pagina' => $resultado['pagina'] + 1]))) ?>">Siguiente</a><?php endif; ?>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <?php if (!$error): ?>
    <script>
        (function () {
            var filas = Array.prototype.slice.call(document.querySelectorAll('#cuerpo tr'));
            var comboLocal = document.getElementById('combo-local');
            var fLocal = document.getElementById('f-local');
            var fLocalId = document.getElementById('f-local-id');
            var menuLocal = document.getElementById('menu-locales');
            var sinLocales = document.getElementById('sin-locales');
            var opcionesLocal = Array.prototype.slice.call(document.querySelectorAll('#opciones-local [role="option"]'));
            var localSeleccionado = null;
            var indiceActivo = -1;

            var idLocalGuardado = fLocalId.value;
            var opcionGuardada = opcionesLocal.find(function (opcion) {
                return idLocalGuardado && opcion.dataset.localId === idLocalGuardado;
            });
            if (opcionGuardada) {
                localSeleccionado = idLocalGuardado;
                fLocal.value = opcionGuardada.textContent;
                opcionesLocal.forEach(function (opcion) {
                    opcion.setAttribute('aria-selected', opcion === opcionGuardada ? 'true' : 'false');
                });
            } else if (fLocal.value) {
                opcionesLocal[0].setAttribute('aria-selected', 'false');
            }
            filas.forEach(function (tr) {
                tr.addEventListener('click', function (e) {
                    if (!e.target.closest('a')) window.location.href = tr.dataset.href;
                });
            });

            // Minúsculas y sin acentos para que "si" y "Sí" coincidan
            function norm(s) {
                return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
            }

            function opcionesVisibles() {
                return opcionesLocal.filter(function (opcion) { return !opcion.hidden; });
            }

            function activarOpcion(indice) {
                opcionesLocal.forEach(function (opcion) { delete opcion.dataset.activa; });
                var visibles = opcionesVisibles();
                indiceActivo = indice;
                if (indice >= 0 && indice < visibles.length) {
                    visibles[indice].dataset.activa = '1';
                    fLocal.setAttribute('aria-activedescendant', visibles[indice].id);
                    visibles[indice].scrollIntoView({ block: 'nearest' });
                } else {
                    indiceActivo = -1;
                    fLocal.removeAttribute('aria-activedescendant');
                }
            }

            function abrirLocales(mostrarTodos) {
                var texto = mostrarTodos ? '' : norm(fLocal.value);
                opcionesLocal.forEach(function (opcion) {
                    opcion.hidden = opcion.dataset.localId
                        ? norm(opcion.textContent).indexOf(texto) === -1
                        : texto !== '';
                });
                sinLocales.hidden = opcionesVisibles().length !== 0;
                menuLocal.hidden = false;
                fLocal.setAttribute('aria-expanded', 'true');
                activarOpcion(-1);
            }

            function cerrarLocales() {
                menuLocal.hidden = true;
                fLocal.setAttribute('aria-expanded', 'false');
                activarOpcion(-1);
            }

            function elegirLocal(opcion) {
                localSeleccionado = opcion.dataset.localId || null;
                fLocal.value = localSeleccionado === null ? '' : opcion.textContent;
                fLocalId.value = localSeleccionado || '';
                opcionesLocal.forEach(function (item) {
                    item.setAttribute('aria-selected', item === opcion ? 'true' : 'false');
                });
                cerrarLocales();
                fLocal.focus();
            }

            fLocal.addEventListener('input', function () {
                localSeleccionado = null;
                fLocalId.value = '';
                opcionesLocal.forEach(function (opcion) {
                    opcion.setAttribute('aria-selected', !opcion.dataset.localId && !fLocal.value ? 'true' : 'false');
                });
                abrirLocales(false);
            });
            fLocal.addEventListener('click', function () {
                if (menuLocal.hidden) abrirLocales(localSeleccionado !== null);
            });
            fLocal.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (menuLocal.hidden) abrirLocales(localSeleccionado !== null);
                    var visibles = opcionesVisibles();
                    if (visibles.length) {
                        var siguiente = e.key === 'ArrowDown'
                            ? Math.min(indiceActivo + 1, visibles.length - 1)
                            : (indiceActivo < 0 ? visibles.length - 1 : Math.max(indiceActivo - 1, 0));
                        activarOpcion(siguiente);
                    }
                } else if (e.key === 'Enter' && !menuLocal.hidden && indiceActivo >= 0) {
                    e.preventDefault();
                    elegirLocal(opcionesVisibles()[indiceActivo]);
                } else if (e.key === 'Escape' || e.key === 'Tab') {
                    cerrarLocales();
                }
            });
            document.getElementById('abrir-locales').addEventListener('mousedown', function (e) { e.preventDefault(); });
            document.getElementById('abrir-locales').addEventListener('click', function () {
                if (menuLocal.hidden) {
                    fLocal.focus();
                    abrirLocales(localSeleccionado !== null);
                } else {
                    cerrarLocales();
                    fLocal.focus();
                }
            });
            opcionesLocal.forEach(function (opcion) {
                opcion.addEventListener('click', function () { elegirLocal(opcion); });
            });
            document.addEventListener('pointerdown', function (e) {
                if (!comboLocal.contains(e.target)) cerrarLocales();
            });

        })();
    </script>
    <?php endif; ?>
</body>
</html>
