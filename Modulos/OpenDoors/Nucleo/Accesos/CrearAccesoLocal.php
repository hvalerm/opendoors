<?php
require_once __DIR__ . '/../../../../util/Seguridad/verificar.php';
require_once __DIR__ . '/../util/db.php';
require_once __DIR__ . '/../util/vigencia_accesos.php';
require_once __DIR__ . '/../../../../util/Seguridad/modulos.php';
requerirSesion();
$empresaOpenDoors = empresaOpenDoors();

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$idLocal = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$embed = isset($_GET['embed']) || isset($_POST['embed']);
$local = null;
$error = '';
$creado = null;
$telefonoSoporte = null;
$errorTelefonoSoporte = false;
$requiereConsentimientoUbicacion = false;
$desde = is_string($_POST['activo_desde'] ?? null) ? trim($_POST['activo_desde']) : '';
$hasta = is_string($_POST['activo_hasta'] ?? null) ? trim($_POST['activo_hasta']) : '';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function generarToken(int $largo = 250): string
{
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $max = strlen($chars) - 1;
    $t = '';
    for ($i = 0; $i < $largo; $i++) {
        $t .= $chars[random_int(0, $max)];
    }
    return $t;
}

try {
    $pdo = getOpenDoorsPDO();
    if ($idLocal) {
        $stmt = $pdo->prepare(
            'SELECT l.idLocal AS id_local, l.idEmpresa AS id_empresa, l.nombreLocal AS nombre_local, l.direccionLocal AS direccion_local,
                    l.latitud, l.longitud, ? AS nombre_empresa, l.habilitado, l.zonaHoraria
             FROM v_od_locales l
             WHERE l.idLocal = ? AND l.idEmpresa = ? AND l.visible = 1'
        );
        $stmt->execute([$empresaOpenDoors['nombre_empresa'], $idLocal, (int) $empresaOpenDoors['id_empresa']]);
        $local = $stmt->fetch() ?: null;
    }
    $requiereConsentimientoUbicacion = $local
        && ($local['latitud'] === null || $local['longitud'] === null);
    if ($requiereConsentimientoUbicacion) {
        try {
            $telefonoSoporte = obtenerTelefonoSoporte(getPDO());
        } catch (PDOException $e) {
            error_log('Error al obtener el teléfono de soporte en CrearAccesoLocal: ' . $e->getMessage());
            $errorTelefonoSoporte = true;
        }
    }

    if ($local && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $d1 = fechaAccesoEnUtc($desde, $local['zonaHoraria']);
        $d2 = fechaAccesoEnUtc($hasta, $local['zonaHoraria']);
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($requiereConsentimientoUbicacion && ($_POST['acepta_sin_ubicacion'] ?? '') !== '1') {
            $error = 'Debes aceptar que el acceso permitirá abrir la puerta desde cualquier ubicación mientras el local no tenga coordenadas.';
        } elseif (!$d1 || !$d2) {
            $error = 'Ingresa fechas y horas válidas. Las horas omitidas o repetidas por un cambio de horario no se aceptan.';
        } elseif ($d2 <= $d1) {
            $error = 'La fecha "Activo hasta" debe ser posterior a "Activo desde".';
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO v_od_accesos (activoDesde, activoHasta, idLocal, idEmpresa, token) VALUES (?, ?, ?, ?, ?)'
            );
            for ($intento = 0; $intento < 5 && !$creado; $intento++) {
                $token = generarToken();
                try {
                    $ins->execute([
                        $d1, $d2,
                        $local['id_local'], $local['id_empresa'], $token,
                    ]);
                    $creado = ['id' => $pdo->lastInsertId(), 'token' => $token];
                } catch (PDOException $e) {
                    // 1062 = token duplicado: se reintenta con otro token
                    if (($e->errorInfo[1] ?? 0) != 1062) {
                        throw $e;
                    }
                }
            }
            if (!$creado) {
                $error = 'No se pudo generar un token único. Inténtalo de nuevo.';
            }
        }
    }
} catch (PDOException $e) {
    error_log('Error en CrearAccesoLocal: ' . $e->getMessage());
    $error = $e->getCode() === '42S22' || ($e->errorInfo[1] ?? null) === 1054
        ? 'La vista v_od_locales no expone latitud y longitud. Actualízala con migraciones/ubicacion_accesos.sql y vuelve a intentarlo.'
        : 'Ocurrió un error al consultar o guardar el acceso.';
}
$urlLista = urlEmpresaOpenDoors('SeleccionarLocalAcceso' . ($embed ? '?embed=1' : ''), (int) $empresaOpenDoors['id_empresa']);
$urlVolver = urlEmpresaOpenDoors('../Locales/localSeleccionado?id=' . (int) $idLocal . ($embed ? '&embed=1' : ''), (int) $empresaOpenDoors['id_empresa']);
$urlSoporte = $telefonoSoporte !== null
    ? 'https://wa.me/' . $telefonoSoporte . '?text=' . rawurlencode(
        'Hola, necesito configurar las coordenadas del local "' . ($local['nombre_local'] ?? '') . '" en OpenDoors.'
    )
    : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Crear acceso | Administrar Alojamiento</title>
    <link rel="icon" type="image/png" href="../../../img/SIM.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background: <?= $embed ? '#fff' : '#f2f5f7' ?>; color: #1b2a35; padding: 24px; }
        .panel { max-width: 640px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { font-size: 1.4rem; margin-bottom: 18px; }
        h2 { font-size: 1.1rem; margin: 22px 0 12px; }
        dl { display: grid; grid-template-columns: 140px 1fr; gap: 10px 16px; margin-bottom: 8px; }
        dt { color: #6b7a86; }
        label { display: block; margin-bottom: 14px; color: #6b7a86; }
        input[type=datetime-local] { display: block; width: 100%; margin-top: 6px; padding: 10px; border: 1px solid #c9d3da; border-radius: 8px; font: inherit; color: #1b2a35; }
        .acciones { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 8px; }
        .btn { display: inline-block; border: none; border-radius: 8px; padding: 12px 22px; font: inherit; font-weight: 600; color: #fff; background: #3a8fb7; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #2f7897; }
        .btn.enlace { background: #6b7a86; }
        .consentimiento { margin: 8px 0 14px; padding: 14px; border: 1px solid #e6a23c; border-radius: 8px; background: #fff8e8; color: #604214; line-height: 1.45; }
        .consentimiento label { display: flex; align-items: flex-start; gap: 10px; margin: 0; color: inherit; }
        .consentimiento input { flex: none; width: 18px; height: 18px; margin-top: 2px; accent-color: #3a8fb7; }
        .aviso-soporte { margin-top: 10px; color: #6b7a86; font-size: .9rem; }
        .error { background: #fdecea; color: #b3261e; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; }
        .ok { background: #e6f4ea; color: #1e7e34; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; }
        .linkfila { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: 10px; }
        .linkfila .token { flex: 1 1 260px; margin-top: 0; }
        .btn.wsp { background: #25a244; }
        .token { word-break: break-all; font-family: Consolas, monospace; font-size: .85rem; background: #f2f5f7; padding: 10px; border-radius: 8px; margin-top: 8px; color: #1b2a35; }
    </style>
</head>
<body>
    <section class="panel">
        <?php if (!$local): ?>
            <h1><?= $error !== '' ? 'No se pudo cargar el local' : 'Local no encontrado' ?></h1>
            <p><?= $h($error !== '' ? $error : 'El local no existe o no pertenece a tu empresa.') ?></p>
            <div class="acciones" style="margin-top:18px"><a class="btn enlace" href="<?= $h($urlLista) ?>">Volver a la lista</a></div>
        <?php else: ?>
            <h1>Crear acceso</h1>
            <dl>
                <dt>Local</dt><dd><?= $h($local['nombre_local']) ?></dd>
                <dt>Dirección</dt><dd><?= $h($local['direccion_local']) ?></dd>
                <dt>Empresa</dt><dd><?= $h($local['nombre_empresa']) ?></dd>
                <dt>Habilitado</dt><dd><?= $local['habilitado'] ? 'Sí' : 'No' ?></dd>
            </dl>

            <?php if ($creado): ?>
                <div class="ok">
                    Acceso creado correctamente.
                    <?php $link = URL_BASE . '/accesoPuerta?token=' . rawurlencode($creado['token']); ?>
                    <div class="linkfila">
                        <div class="token" id="linkAcceso"><?= $h($link) ?></div>
                        <button type="button" class="btn" id="btnCopiar">Copiar link</button>
                        <a class="btn wsp" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($link) ?>">Compartir por WhatsApp</a>
                    </div>
                </div>
                <div class="acciones">
                    <a class="btn" href="<?= $h(urlEmpresaOpenDoors('CrearAccesoLocal?id=' . (int) $local['id_local'] . ($embed ? '&embed=1' : ''), (int) $empresaOpenDoors['id_empresa'])) ?>">Crear otro acceso</a>
                    <a class="btn enlace" href="<?= $h($urlVolver) ?>">Volver al local</a>
                </div>
            <?php else: ?>
                <h2>Datos del acceso</h2>
                <p>Horario del local: <?= $h($local['zonaHoraria']) ?></p>
                <?php if ($error): ?><div class="error"><?= $h($error) ?></div><?php endif; ?>
                <form method="post" action="CrearAccesoLocal">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="empresa" value="<?= (int) $empresaOpenDoors['id_empresa'] ?>">
                    <input type="hidden" name="id" value="<?= (int) $local['id_local'] ?>">
                    <?php if ($embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                    <label>Activo desde
                        <input type="datetime-local" name="activo_desde" required value="<?= $h($desde) ?>">
                    </label>
                    <label>Activo hasta
                        <input type="datetime-local" name="activo_hasta" required value="<?= $h($hasta) ?>">
                    </label>
                    <?php if ($requiereConsentimientoUbicacion): ?>
                        <div class="consentimiento">
                            <label for="aceptaSinUbicacion">
                                <input type="checkbox" id="aceptaSinUbicacion" name="acepta_sin_ubicacion" value="1"
                                    <?= ($_POST['acepta_sin_ubicacion'] ?? '') === '1' ? 'checked' : '' ?> required>
                                <span>Entiendo y acepto que, al no estar configuradas las coordenadas del local, el huésped podrá abrir la puerta desde cualquier ubicación. La empresa no se responsabiliza por aperturas realizadas fuera del local. Para restringir la apertura por ubicación, debo contactar a soporte para configurar las coordenadas.</span>
                            </label>
                            <?php if ($urlSoporte !== null): ?>
                                <p style="margin-top:10px"><a class="btn wsp" href="<?= $h($urlSoporte) ?>" target="_blank" rel="noopener">Contactar a soporte por WhatsApp</a></p>
                            <?php else: ?>
                                <p class="aviso-soporte"><?= $errorTelefonoSoporte
                                    ? 'No se pudo consultar el contacto de soporte. Inténtalo más tarde.'
                                    : 'El contacto de WhatsApp de soporte no está disponible por el momento.' ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($local['latitud'] !== null || $local['longitud'] !== null): ?>
                        <dl>
                            <?php if ($local['latitud'] !== null): ?>
                                <dt>Latitud</dt><dd><?= $h($local['latitud']) ?></dd>
                            <?php endif; ?>
                            <?php if ($local['longitud'] !== null): ?>
                                <dt>Longitud</dt><dd><?= $h($local['longitud']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    <?php endif; ?>
                    <div class="acciones">
                        <button type="submit" class="btn">Crear acceso</button>
                        <a class="btn enlace" href="<?= $h($urlVolver) ?>">Cancelar</a>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <script>
        const btnCopiar = document.getElementById('btnCopiar');
        if (btnCopiar) {
            btnCopiar.addEventListener('click', async () => {
                const texto = document.getElementById('linkAcceso').textContent.trim();
                try {
                    await navigator.clipboard.writeText(texto);
                } catch (e) {
                    const ta = document.createElement('textarea');
                    ta.value = texto;
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    ta.remove();
                }
                btnCopiar.textContent = '¡Copiado!';
                setTimeout(() => { btnCopiar.textContent = 'Copiar link'; }, 2000);
            });
        }
    </script>
</body>
</html>
