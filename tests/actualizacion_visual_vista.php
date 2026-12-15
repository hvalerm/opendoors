<?php
declare(strict_types=1);

$vista = $_GET['vista'] ?? '';
$simularFallos = ($_GET['fallos'] ?? '') === '1';
$archivos = [
    'resumen' => __DIR__ . '/../Modulos/OpenDoors/Nucleo/Dashboard/resumen.php',
    'estado' => __DIR__ . '/../Modulos/OpenDoors/Nucleo/Microcontroladores/verEstado.php',
];
if (!isset($archivos[$vista])) {
    http_response_code(400);
    exit('Vista no válida.');
}
$codigo = file_get_contents($archivos[$vista]);
if ($codigo === false || !preg_match('~<script>\s*(\(function \(\) \{.*?</script>)~s', $codigo, $script)) {
    http_response_code(500);
    exit('No se pudo cargar el script de la vista.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Prueba de vista</title></head>
<body>
<?php if ($vista === 'resumen'): ?>
    <p id="avisoDashboard" hidden></p><p id="actualizacionDashboard"></p><button id="reintentarDashboard" hidden>Reintentar</button>
    <div id="resumenDashboard">
        <div class="caja"><h2>Atención</h2><div class="alerta">El dispositivo de <span data-nombre-local>Local A</span> no responde</div></div>
        <div class="tarjeta verde"><div class="n">1</div><div class="t">Dispositivos activos</div></div>
        <div class="caja"><h2>Dispositivos</h2><table><tbody><tr><td>Local A</td><td>Activo</td></tr></tbody></table></div>
    </div>
<?php else: ?>
    <p id="avisoEstado" hidden></p><p id="actualizacionEstado"></p><button id="reintentarEstado" hidden>Reintentar</button>
    <p id="sinDispositivos" hidden>Sin dispositivos</p>
    <div class="filtros" id="filtrosEstado">
        <input data-col="1"><select data-col="5" data-exacto="1"><option value="">Todos</option><option>Activo</option></select>
    </div>
    <p id="contador"></p>
    <div id="tarjetasEstado"><article class="tarjeta activo">
        <h2>Dispositivo de Local A</h2><span data-col="0" hidden>1</span>
        <dl><div><dt>Estado</dt><dd data-col="5">Activo</dd></div>
        <div><dt>Habilitado</dt><dd data-col="6">Sí</dd></div>
        <div><dt>Local</dt><dd data-col="1">Local A</dd></div>
        <div><dt>Empresa</dt><dd data-col="2">Empresa A</dd></div>
        <div><dt>Última consulta</dt><dd>Ahora</dd></div>
        <div><dt>Última apertura</dt><dd>Antes</dd></div></dl>
    </article></div>
    <p id="sinResultados" hidden>Sin resultados</p>
<?php endif; ?>
<script>
    Object.defineProperty(document, 'hidden', { configurable: true, value: false });
    window.llamadas = 0;
    window.fetch = async function () {
        window.llamadas++;
        if (<?= $simularFallos ? 'true' : 'false' ?> && window.llamadas <= 5) {
            throw new Error('red');
        }
        return { ok: true, status: 200, json: async function () {
            return <?= $vista === 'resumen'
                ? "{ resumen: '<div class=\"tarjeta\"><div class=\"n\">2</div><div class=\"t\">Dispositivos activos</div></div>' }"
                : "{ tarjetas: '<article class=\"tarjeta\"><h2>Dispositivo de Local A</h2><span data-col=\"1\">Local A</span><span data-col=\"5\">Inactivo</span></article>' }" ?>;
        }};
    };
</script>
<script src="../util/Interfaz/actualizacionVisual.js"></script>
<script><?= $script[1] ?>
</body>
</html>
