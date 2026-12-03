<?php
require_once __DIR__ . '/util/Seguridad/verificar.php';
require_once __DIR__ . '/util/BaseDatos/db.php';
require_once __DIR__ . '/util/Seguridad/intentos_login.php';
require_once __DIR__ . '/util/Cuentas/recuperar_comun.php';

iniciarSesionSegura();
$cuentaPendiente = $_SESSION['rec_sesiones_pendientes'] ?? 0;
$mostrarDecision = is_int($cuentaPendiente) && $cuentaPendiente > 0;
if (!$mostrarDecision && haySesionActiva()) {
    recRedirigir('ModoOrquestista/Orquestista');
}

$error = '';

if ($mostrarDecision) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $decision = (string) ($_POST['cerrar_sesiones'] ?? '');
        if (!recCsrfValido()) {
            $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
        } elseif ($decision === 'si') {
            try {
                $pdo = getPDO();
                $pdo->prepare('DELETE FROM v_emp_sesiones_persistentes WHERE idCuenta = ?')->execute([$cuentaPendiente]);
            } catch (PDOException $e) {
                error_log('No se pudieron cerrar las sesiones recordadas tras recuperar la contraseña: ' . $e->getMessage());
                $error = 'No se pudieron cerrar las sesiones de otros dispositivos. Inténtalo de nuevo o elige No para continuar sin cerrarlas.';
            }
        } elseif ($decision !== 'no') {
            $error = 'Selecciona Sí o No para continuar.';
        }

        if ($error === '') {
            if (!session_regenerate_id(true)) {
                error_log('No se pudo renovar la sesión después de decidir sobre las sesiones recordadas.');
                $error = 'No se pudo completar la solicitud. Inténtalo de nuevo.';
            } else {
                unset($_SESSION['rec_sesiones_pendientes']);
                recRedirigir('login?cambiada=1');
            }
        }
    }
}

if (!$mostrarDecision) {
    $idCuenta = (int) ($_SESSION['rec_cuenta'] ?? 0);
    if ($idCuenta <= 0) {
        recRedirigir('recuperar_password');
    }

    try {
        $pdo = getPDO();
        // Solo se puede cambiar la contraseña con un código ya verificado y vigente
        $q = $pdo->prepare('SELECT 1 FROM v_emp_recuperacion_password WHERE idCuenta = ? AND verificado = 1 AND expira > NOW()');
        $q->execute([$idCuenta]);
        if (!$q->fetchColumn()) {
            unset($_SESSION['rec_cuenta']);
            recRedirigir('recuperar_password?vencido=1');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $p1 = (string) ($_POST['password'] ?? '');
            $p2 = (string) ($_POST['password2'] ?? '');

            if (!recCsrfValido()) {
                $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
            } elseif (!hash_equals($p1, $p2)) {
                $error = 'Las contraseñas no coinciden. Escríbelas de nuevo.';
            } elseif (mb_strlen($p1, 'UTF-8') < REC_PASSWORD_MIN) {
                $error = 'La contraseña debe tener al menos ' . REC_PASSWORD_MIN . ' caracteres.';
            } elseif (strlen($p1) > REC_PASSWORD_MAX) {
                $error = 'La contraseña es demasiado larga.';
            } else {
                $pdo->beginTransaction();
                // Consumir el código y cambiar la contraseña van juntos; el código solo sirve una vez
                $d = $pdo->prepare('DELETE FROM v_emp_recuperacion_password WHERE idCuenta = ? AND verificado = 1 AND expira > NOW()');
                $d->execute([$idCuenta]);
                if ($d->rowCount() !== 1) {
                    $pdo->rollBack();
                    unset($_SESSION['rec_cuenta']);
                    recRedirigir('recuperar_password?vencido=1');
                }
                $pdo->prepare('UPDATE v_emp_cuentas SET pwd = ? WHERE idCuenta = ?')
                    ->execute([password_hash($p1, PASSWORD_ARGON2ID), $idCuenta]);
                $pdo->commit();

                // También se libera un posible bloqueo por intentos de login
                try {
                    limpiarIntentos($pdo, claveIntentos((string) ($_SESSION['rec_correo'] ?? '')));
                } catch (PDOException $e) {
                    error_log('No se pudo reiniciar los intentos de login: ' . $e->getMessage());
                }
                unset($_SESSION['rec_cuenta'], $_SESSION['rec_correo'], $_SESSION['rec_ultimo_envio']);
                $_SESSION['rec_sesiones_pendientes'] = $idCuenta;
                $mostrarDecision = true;
                if (session_regenerate_id(true)) {
                    recRedirigir('nueva_password?sesiones=1');
                }
                error_log('No se pudo renovar la sesión después de recuperar la contraseña.');
                $error = 'La contraseña se actualizó, pero no se pudo renovar la sesión. Elige si quieres cerrar las sesiones recordadas.';
            }
        }
    } catch (PDOException $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Error en nueva_password: ' . $e->getMessage());
        $error = 'No se pudo cambiar la contraseña. Inténtalo más tarde.';
    }
}

if ($mostrarDecision) {
    recInicio(
        'Sesiones en otros dispositivos',
        'Tu contraseña se actualizó. ¿Quieres cerrar las sesiones recordadas en todos tus dispositivos?'
        . ' Si eliges No, esas sesiones seguirán activas.',
        $error
    );
    ?>
        <form method="post" action="nueva_password" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= recEscapar(recCsrf()) ?>">
            <div class="choices">
                <button type="submit" class="choice" name="cerrar_sesiones" value="si">Sí</button>
                <button type="submit" class="choice" name="cerrar_sesiones" value="no">No</button>
            </div>
        </form>
<?php
    recFin(false);
    exit;
}

recInicio('Nueva contraseña', 'Escribe tu nueva contraseña dos veces para confirmarla.', $error);
?>
        <form method="post" action="nueva_password" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= recEscapar(recCsrf()) ?>">
            <div class="field">
                <label for="password">Nueva contraseña</label>
                <input type="password" id="password" name="password" minlength="<?= REC_PASSWORD_MIN ?>" required autofocus autocomplete="new-password">
                <p class="ayuda">Mínimo <?= REC_PASSWORD_MIN ?> caracteres.</p>
            </div>
            <div class="field">
                <label for="password2">Repite la contraseña</label>
                <input type="password" id="password2" name="password2" minlength="<?= REC_PASSWORD_MIN ?>" required autocomplete="new-password">
            </div>
            <button type="submit" class="submit">Cambiar contraseña</button>
        </form>
<?php recFin();
