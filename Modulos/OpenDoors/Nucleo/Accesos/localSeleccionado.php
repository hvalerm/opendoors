<?php
require_once __DIR__ . '/../../../../util/Seguridad/verificar.php';
require_once __DIR__ . '/../util/db.php';
require_once __DIR__ . '/../../../../util/Seguridad/modulos.php';
requerirSesion();
$empresaOpenDoors = empresaOpenDoors();

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$idLocal = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$embed = isset($_GET['embed']);
$local = null;

// Solo se accede a locales de la empresa de la cuenta con sesión iniciada
try {
    if ($idLocal) {
        $stmt = getOpenDoorsPDO()->prepare(
            'SELECT l.idLocal AS id_local, l.nombreLocal AS nombre_local, l.direccionLocal AS direccion_local, ? AS nombre_empresa, l.habilitado
             FROM v_od_locales l
             WHERE l.idLocal = ? AND l.idEmpresa = ? AND l.eliminado = 0'
        );
        $stmt->execute([$empresaOpenDoors['nombre_empresa'], $idLocal, (int) $empresaOpenDoors['id_empresa']]);
        $local = $stmt->fetch() ?: null;
    }
} catch (PDOException $e) {
    error_log('Error en Accesos/localSeleccionado: ' . $e->getMessage());
}
$urlLista = urlEmpresaOpenDoors('SeleccionarLocalAcceso' . ($embed ? '?embed=1' : ''), (int) $empresaOpenDoors['id_empresa']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Local seleccionado | Administrar Alojamiento</title>
    <link rel="icon" type="image/png" href="../../../img/OpenDoors.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; background: <?= $embed ? '#fff' : '#f2f5f7' ?>; color: #1b2a35; padding: 24px; }
        .panel { max-width: 640px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        h1 { font-size: 1.4rem; margin-bottom: 18px; }
        dl { display: grid; grid-template-columns: 140px 1fr; gap: 10px 16px; margin-bottom: 24px; }
        dt { color: #6b7a86; }
        .acciones { display: flex; gap: 12px; flex-wrap: wrap; }
        .btn { display: inline-block; border: none; border-radius: 8px; padding: 12px 22px; font: inherit; font-weight: 600; color: #fff; background: #3a8fb7; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #2f7897; }
        .btn.enlace { background: #6b7a86; }
        .btn.enlace:hover { background: #55636d; }
    </style>
</head>
<body>
    <section class="panel">
        <?php if (!$local): ?>
            <h1>Local no encontrado</h1>
            <p>El local no existe o no pertenece a tu empresa.</p>
            <div class="acciones" style="margin-top:18px"><a class="btn enlace" href="<?= $h($urlLista) ?>">Volver a la lista</a></div>
        <?php else: ?>
            <h1><?= $h($local['nombre_local']) ?></h1>
            <dl>
                <dt>Nombre</dt><dd><?= $h($local['nombre_local']) ?></dd>
                <dt>Dirección</dt><dd><?= $h($local['direccion_local']) ?></dd>
                <dt>Empresa</dt><dd><?= $h($local['nombre_empresa']) ?></dd>
                <dt>Habilitado</dt><dd><?= $local['habilitado'] ? 'Sí' : 'No' ?></dd>
            </dl>
            <div class="acciones">
                <a class="btn" href="<?= $h(urlEmpresaOpenDoors('CrearAccesoLocal?id=' . (int) $local['id_local'] . ($embed ? '&embed=1' : ''), (int) $empresaOpenDoors['id_empresa'])) ?>">Crear Acceso de este local</a>
                <a class="btn enlace" href="<?= $h($urlLista) ?>">Volver a la lista</a>
            </div>
        <?php endif; ?>
    </section>
</body>
</html>
