<?php
require_once __DIR__ . '/../../../../util/Seguridad/verificar.php';
require_once __DIR__ . '/../util/db.php';
require_once __DIR__ . '/../util/vigencia_accesos.php';
require_once __DIR__ . '/../../../../util/Seguridad/modulos.php';
requerirSesion();
$empresaOpenDoors = empresaOpenDoors();

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$idAcceso = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$embed = isset($_GET['embed']) || isset($_POST['embed']);
$filtros = [];
foreach (['f_id', 'f_desde', 'f_hasta', 'f_local', 'f_local_id', 'f_empresa', 'f_ejecutado', 'f_habilitado', 'f_enrango'] as $claveFiltro) {
    $valor = $_POST[$claveFiltro] ?? $_GET[$claveFiltro] ?? null;
    if ($valor !== null) {
        if (!is_string($valor)) {
            http_response_code(400);
            exit('Filtro no válido.');
        }
        $filtros[$claveFiltro] = $valor;
    }
}
$urlLista = urlEmpresaOpenDoors('listarAccesos' . ($embed ? '?embed=1' : ''), (int) $empresaOpenDoors['id_empresa']);
if ($filtros) {
    $urlLista .= (str_contains($urlLista, '?') ? '&' : '?') . http_build_query($filtros);
}
$acceso = null;
$error = '';
$mensaje = '';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// Solo accesos de la empresa de la cuenta con sesión iniciada
function cargarAcceso(PDO $pdo, int $idAcceso, int $idEmpresa): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.idAcceso AS id_acceso, a.idEmpresa AS id_empresa, a.activoDesde AS activo_desde, a.activoHasta AS activo_hasta, l.nombreLocal AS nombre_local, ? AS nombre_empresa,
                a.token, a.ejecutado, a.habilitado, l.zonaHoraria, l.idLocal AS id_local
         FROM v_od_accesos a
         INNER JOIN v_od_locales l ON l.idLocal = a.idLocal AND l.idEmpresa = a.idEmpresa
         WHERE a.idAcceso = ? AND a.idEmpresa = ? AND a.visible = 1'
    );
    $stmt->execute([empresaOpenDoors()['nombre_empresa'], $idAcceso, $idEmpresa]);
    return $stmt->fetch() ?: null;
}

$desde = null;
$hasta = null;
$idLocalNuevo = null;
try {
    $pdo = getOpenDoorsPDO();
    $idEmpresa = (int) $empresaOpenDoors['id_empresa'];
    if ($idAcceso) {
        $acceso = cargarAcceso($pdo, $idAcceso, $idEmpresa);
    }

    if ($acceso && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $accion = $_POST['accion'] ?? '';
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($accion === 'toggle') {
            $nuevo = $acceso['habilitado'] ? 0 : 1;
            $pdo->prepare('UPDATE v_od_accesos SET habilitado = ? WHERE idAcceso = ? AND idEmpresa = ? AND visible = 1')
                ->execute([$nuevo, $acceso['id_acceso'], $acceso['id_empresa']]);
            $mensaje = $nuevo ? 'El acceso fue habilitado.' : 'El acceso fue deshabilitado.';
        } elseif ($accion === 'actualizar') {
            $desde = is_string($_POST['activo_desde'] ?? null) ? trim($_POST['activo_desde']) : '';
            $hasta = is_string($_POST['activo_hasta'] ?? null) ? trim($_POST['activo_hasta']) : '';
            $idLocalNuevo = filter_var($_POST['id_local'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $ejecutadoNuevo = ($_POST['ejecutado'] ?? '') === '1' ? 1 : 0;
            $habilitadoNuevo = ($_POST['habilitado'] ?? '') === '1' ? 1 : 0;
            $chk = $pdo->prepare('SELECT zonaHoraria FROM v_od_locales WHERE idLocal = ? AND idEmpresa = ? AND eliminado = 0');
            $chk->execute([$idLocalNuevo ?: 0, $acceso['id_empresa']]);
            $zonaDestino = $chk->fetchColumn();
            $d1 = $zonaDestino !== false ? fechaAccesoEnUtc($desde, $zonaDestino) : null;
            $d2 = $zonaDestino !== false ? fechaAccesoEnUtc($hasta, $zonaDestino) : null;
            if ($idLocalNuevo === (int) $acceso['id_local'] && $zonaDestino !== false) {
                // Conservar el instante original si se guardó una hora repetida.
                foreach (['activo_desde' => $desde, 'activo_hasta' => $hasta] as $campo => $valor) {
                    $utcOriginal = $acceso[$campo];
                    $formato = strlen($valor) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
                    if ($valor === mostrarFechaAcceso($utcOriginal, $zonaDestino, $formato)) {
                        if ($campo === 'activo_desde') {
                            $d1 = $utcOriginal;
                        } else {
                            $d2 = $utcOriginal;
                        }
                    }
                }
            }
            if ($zonaDestino === false) {
                $error = 'El local seleccionado no es válido.';
            } elseif (!$d1 || !$d2) {
                $error = 'Ingresa fechas y horas válidas. Las horas omitidas o repetidas por un cambio de horario no se aceptan.';
            } elseif ($d2 <= $d1) {
                $error = 'La fecha "Activo hasta" debe ser posterior a "Activo desde".';
            } else {
                $pdo->prepare(
                    'UPDATE v_od_accesos SET activoDesde = ?, activoHasta = ?, idLocal = ?, ejecutado = ?, habilitado = ?
                     WHERE idAcceso = ? AND idEmpresa = ? AND visible = 1'
                )->execute([
                    $d1, $d2, $idLocalNuevo,
                    $ejecutadoNuevo, $habilitadoNuevo, $acceso['id_acceso'], $acceso['id_empresa'],
                ]);
                $acceso = cargarAcceso($pdo, $idAcceso, $idEmpresa);
                if ($acceso) {
                    header('Location: ' . $urlLista, true, 303);
                    exit;
                }
            }
        } else {
            $error = 'Acción no válida.';
        }
        if (!$error) {
            $acceso = cargarAcceso($pdo, $idAcceso, $idEmpresa);
        }
    }
} catch (PDOException $e) {
    error_log('Error en vetanaDelAcceso: ' . $e->getMessage());
    $error = 'Ocurrió un error al actualizar el acceso.';
}

$locales = [];
if ($acceso) {
    try {
        $st = getOpenDoorsPDO()->prepare('SELECT idLocal AS id_local, nombreLocal AS nombre_local, zonaHoraria
            FROM v_od_locales WHERE idEmpresa = ? AND eliminado = 0 ORDER BY nombreLocal');
        $st->execute([$acceso['id_empresa']]);
        $locales = $st->fetchAll();
    } catch (PDOException $e) {
        error_log('Error en vetanaDelAcceso (locales): ' . $e->getMessage());
    }
}
$link = $acceso ? $urlAccesoPuerta . '?token=' . rawurlencode($acceso['token']) : '';
$valDesde = $desde ?? ($acceso ? mostrarFechaAcceso($acceso['activo_desde'], $acceso['zonaHoraria'], 'Y-m-d\TH:i:s') : '');
$valHasta = $hasta ?? ($acceso ? mostrarFechaAcceso($acceso['activo_hasta'], $acceso['zonaHoraria'], 'Y-m-d\TH:i:s') : '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso | Administrar Alojamiento</title>
    <link rel="icon" type="image/png" href="../../../img/OpenDoors.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background: <?= $embed ? '#fff' : '#f2f5f7' ?>; color: #1b2a35; padding: 24px; }
        .panel { max-width: 680px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { font-size: 1.4rem; margin-bottom: 18px; }
        dl { display: grid; grid-template-columns: 140px 1fr; gap: 10px 16px; margin-bottom: 20px; align-items: center; }
        dt { color: #6b7a86; }
        dd { word-break: break-all; }
        dd input, dd select { width: 100%; padding: 9px 10px; border: 1px solid #c9d3da; border-radius: 8px; font: inherit; color: #1b2a35; background: #fff; }
        dd input[type="checkbox"] { width: 20px; height: 20px; padding: 0; accent-color: #3a8fb7; cursor: pointer; }
        .chk { display: flex; align-items: center; gap: 8px; cursor: pointer; }
        .chk input[type="checkbox"] { flex-shrink: 0; }
        .nota { color: #6b7a86; font-size: .85rem; }
        .acciones { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .btn { display: inline-block; border: none; border-radius: 8px; padding: 12px 22px; font: inherit; font-weight: 600; color: #fff; background: #3a8fb7; cursor: pointer; text-decoration: none; }
        .btn.peligro { background: #b3261e; }
        .btn.ok { background: #25a244; }
        .btn.wsp { background: #25a244; }
        .btn.enlace { background: #6b7a86; }
        .error { background: #fdecea; color: #b3261e; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; }
        .exito { background: #e6f4ea; color: #1e7e34; padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; }
        .link { word-break: break-all; font-family: Consolas, monospace; font-size: .85rem; background: #f2f5f7; padding: 10px; border-radius: 8px; margin-bottom: 12px; }
    </style>
</head>
<body>
    <section class="panel">
        <?php if (!$acceso): ?>
            <h1>Acceso no encontrado</h1>
            <p>El acceso no existe o no pertenece a tu empresa.</p>
            <div class="acciones" style="margin-top:18px"><a class="btn enlace" href="<?= $h($urlLista) ?>">Volver a la lista</a></div>
        <?php else: ?>
            <h1>Acceso <?= (int) $acceso['id_acceso'] ?></h1>
            <?php if ($error): ?><div class="error"><?= $h($error) ?></div><?php endif; ?>
            <?php if ($mensaje): ?><div class="exito"><?= $h($mensaje) ?></div><?php endif; ?>

            <form method="post" action="vetanaDelAcceso">
                <input type="hidden" name="empresa" value="<?= (int) $empresaOpenDoors['id_empresa'] ?>">
                <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                <input type="hidden" name="id" value="<?= (int) $acceso['id_acceso'] ?>">
                <input type="hidden" name="accion" value="actualizar">
                <?php foreach ($filtros as $claveFiltro => $valorFiltro): ?>
                    <input type="hidden" name="<?= $h($claveFiltro) ?>" value="<?= $h($valorFiltro) ?>">
                <?php endforeach; ?>
                <?php if ($embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <dl>
                    <dt>Local</dt>
                    <dd>
                        <select name="id_local">
                            <?php foreach ($locales as $l): ?>
                                <option value="<?= (int) $l['id_local'] ?>" <?= (int) $l['id_local'] === ($idLocalNuevo ?: (int) $acceso['id_local']) ? 'selected' : '' ?>><?= $h($l['nombre_local'] . ' (' . $l['zonaHoraria'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </dd>
                    <dt>Empresa</dt><dd><?= $h($acceso['nombre_empresa']) ?></dd>
                    <dt>Activo desde</dt><dd><input type="datetime-local" name="activo_desde" step="1" required value="<?= $h($valDesde) ?>"></dd>
                    <dt>Activo hasta</dt><dd><input type="datetime-local" name="activo_hasta" step="1" required value="<?= $h($valHasta) ?>">
                        <p class="nota">Las fechas se interpretan en la zona del local seleccionado. Si cambias de local, revisa las horas antes de guardar: se mantienen como las escribiste, pero pueden corresponder a otro momento.</p></dd>
                    <dt>Ejecutado</dt>
                    <dd><label class="chk"><input type="checkbox" name="ejecutado" value="1" <?= $acceso['ejecutado'] ? 'checked' : '' ?>> <span class="nota">(Debe estar sin marcar para que pueda usarse)</span></label></dd>
                    <dt>Habilitado</dt>
                    <dd><label class="chk"><input type="checkbox" name="habilitado" value="1" <?= $acceso['habilitado'] ? 'checked' : '' ?>> <span class="nota">(Debe estar marcado para que pueda usarse)</span></label></dd>
                </dl>
                <div class="acciones">
                    <button type="submit" class="btn">Actualizar</button>
                    <button type="submit" class="btn <?= $acceso['habilitado'] ? 'peligro' : 'ok' ?>" name="accion" value="toggle" formnovalidate>
                        <?= $acceso['habilitado'] ? 'Deshabilitar acceso' : 'Habilitar acceso' ?>
                    </button>
                </div>
            </form>

            <div class="link" id="linkAcceso"><?= $h($link) ?></div>
            <div class="acciones">
                <button type="button" class="btn" id="btnCopiar">Copiar link</button>
                <a class="btn wsp" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($link) ?>">Compartir por WhatsApp</a>
                <a class="btn enlace" href="<?= $h($urlLista) ?>">Volver a la lista</a>
            </div>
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
