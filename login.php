<?php
require_once __DIR__ . '/util/Seguridad/verificar.php';
require __DIR__ . '/util/BaseDatos/db.php';
require_once __DIR__ . '/util/Seguridad/intentos_login.php';

iniciarSesionSegura();

if (haySesionActiva()) {
    header('Location: ModoOrquestista/Orquestista');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$error = isset($_GET['expirada']) || !empty($_SESSION['sesion_expirada'])
    ? 'Tu sesión expiró. Inicia sesión nuevamente.' : '';
unset($_SESSION['sesion_expirada']);
$usuario = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Solicitud no válida. Recarga la página e inténtalo de nuevo.';
    } elseif ($usuario === '' || $password === '') {
        $error = 'Ingresa tu usuario y contraseña.';
    } else {
        try {
            $pdo = getPDO();
            $clave = claveIntentos($usuario);
            // Si la tabla de intentos aún no existe, el login sigue funcionando (se registra el error)
            $limitarIntentos = true;
            $segBloqueo = 0;
            try {
                $segBloqueo = segundosBloqueado($pdo, $clave);
            } catch (PDOException $e) {
                $limitarIntentos = false;
                error_log('Control de intentos no disponible: ' . $e->getMessage());
            }

            if ($segBloqueo > 0) {
                $error = 'Demasiados intentos fallidos. Inténtalo de nuevo en ' . max((int) ceil($segBloqueo / 60), 1) . ' minuto(s).';
            } else {
            $stmt = $pdo->prepare(
                'SELECT c.idCuenta AS id,
                        COALESCE(NULLIF(TRIM(c.nombreCuenta), \'\'), c.correoCuenta) AS nombre,
                        c.pwd AS password
                 FROM v_emp_cuentas c
                 WHERE c.correoCuenta = ? AND c.habilitado = 1'
            );
            $stmt->execute([$usuario]);
            $row = $stmt->fetch();
            if ($row && password_verify($password, $row['password'])) {
                $vinculos = empresasCuenta($pdo, (int) $row['id']);
                $empresas = empresasHabilitadasCuenta($vinculos);
                if ($vinculos && !$empresas) {
                    throw new DomainException('La cuenta o sus empresas están deshabilitadas. Contacta al administrador.');
                }
                if ($limitarIntentos) {
                    limpiarIntentos($pdo, $clave);
                }
                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('No se pudo renovar la sesión.');
                }
                $pdo->beginTransaction();
                $verificarCuenta = $pdo->prepare('SELECT pwd, versionSesion FROM v_emp_cuentas WHERE idCuenta = ? AND habilitado = 1 FOR UPDATE');
                $verificarCuenta->execute([$row['id']]);
                $cuentaActual = $verificarCuenta->fetch(PDO::FETCH_ASSOC);
                if ($cuentaActual === false || !password_verify($password, $cuentaActual['pwd'])) {
                    throw new DomainException('La cuenta o contraseña ha cambiado. Inicia sesión nuevamente.');
                }
                $vinculos = empresasCuenta($pdo, (int) $row['id']);
                $empresas = empresasHabilitadasCuenta($vinculos);
                if ($vinculos && !$empresas) {
                    throw new DomainException('La cuenta o sus empresas están deshabilitadas. Contacta al administrador.');
                }
                if (isset($_POST['recordar'])) {
                    $selectorPersistente = crearSesionPersistente($pdo, (int) $row['id']);
                }
                $pdo->commit();
                if (isset($selectorPersistente)) {
                    $_SESSION['sesion_persistente'] = $selectorPersistente;
                }
                $_SESSION['version_sesion'] = (int) $cuentaActual['versionSesion'];
                $_SESSION['usuario_id'] = $row['id'];
                if ($empresas) {
                    $_SESSION['empresa_id'] = $empresas[0]['id_empresa'];
                } else {
                    unset($_SESSION['empresa_id'], $_SESSION['empresa_nombre']);
                }
                $_SESSION['nombre'] = $row['nombre'];
                $_SESSION['ultima_actividad'] = time();
                $_SESSION['huella'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
                header('Location: ModoOrquestista/Orquestista');
                exit;
            } else {
                $error = 'Usuario o contraseña incorrectos.';
                if ($limitarIntentos) {
                    $quedan = registrarFallo($pdo, $clave);
                    if ($quedan === 0) {
                        $error = 'Demasiados intentos fallidos. Inténtalo de nuevo en ' . LOGIN_BLOQUEO_MINUTOS . ' minuto(s).';
                    } else {
                        $error .= ' Te ' . ($quedan === 1 ? 'queda 1 intento.' : 'quedan ' . $quedan . ' intentos.');
                    }
                }
            }
            }
        } catch (DomainException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        } catch (PDOException | RuntimeException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Error al iniciar sesión: ' . $e->getMessage());
            $error = 'No se pudo consultar la cuenta. Inténtalo más tarde.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | SIM</title>
    <link rel="icon" type="image/png" href="img/OpenDoors.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Roboto, Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f2027, #203a43, #2c5364);
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 400px;
            background: #fff;
            border-radius: 14px;
            padding: 40px 36px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, .35);
        }
        .logo {
            width: 64px; height: 64px;
            margin: 0 auto 16px;
            border-radius: 16px;
            background: linear-gradient(135deg, #2c5364, #3a8fb7);
            display: flex; align-items: center; justify-content: center;
        }
        .logo svg { width: 34px; height: 34px; fill: none; stroke: #fff; stroke-width: 1.8; }
        h1 { text-align: center; font-size: 1.4rem; color: #1b2a35; }
        .sub { text-align: center; color: #6b7a86; font-size: .9rem; margin: 6px 0 26px; }
        label { display: block; font-size: .85rem; font-weight: 600; color: #34444f; margin-bottom: 6px; }
        .field { margin-bottom: 18px; position: relative; }
        .recordar { display: flex; align-items: center; gap: 8px; margin-bottom: 18px; font-weight: 400; }
        input[type=text], input[type=password] {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #cfd8dc;
            border-radius: 8px;
            font-size: .95rem;
            transition: border-color .2s, box-shadow .2s;
        }
        input:focus { outline: none; border-color: #3a8fb7; box-shadow: 0 0 0 3px rgba(58, 143, 183, .2); }
        #password { padding-right: 48px; }
        .toggle {
            position: absolute; right: 4px; bottom: 4px;
            width: 36px; height: 36px;
            display: grid; place-items: center;
            background: none; border: none; cursor: pointer;
            color: #6b7a86; border-radius: 6px;
        }
        .toggle:focus-visible { outline: 2px solid #3a8fb7; outline-offset: 2px; }
        .toggle[aria-pressed="false"] .ojo-tachado { display: none; }
        button.submit {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: linear-gradient(135deg, #2c5364, #3a8fb7);
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: opacity .2s, transform .1s;
        }
        button.submit:hover { opacity: .92; }
        button.submit:active { transform: scale(.99); }
        button.submit:disabled { opacity: .65; cursor: wait; }
        .error {
            background: #fdecea; color: #b3261e;
            border: 1px solid #f5c2be;
            padding: 10px 12px; border-radius: 8px;
            font-size: .88rem; margin-bottom: 18px;
        }
        footer { text-align: center; color: #9aa7b0; font-size: .78rem; margin-top: 24px; }
    </style>
</head>
<body>
    <main class="card">
        <div class="logo" aria-hidden="true">
            <svg viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 6h6M9 18h6M6 9v6M18 9v6"/>
                <rect x="3" y="3" width="6" height="6" rx="1"/>
                <rect x="15" y="3" width="6" height="6" rx="1"/>
                <rect x="3" y="15" width="6" height="6" rx="1"/>
                <rect x="15" y="15" width="6" height="6" rx="1"/>
            </svg>
        </div>
        <h1>Bienvenido a SIM</h1>
        <p class="sub">Inicia sesión para continuar</p>

        <?php if (isset($_GET['cambiada'])): ?>
            <div style="background:#e8f5ec;color:#17632c;border:1px solid #a9d8b8;padding:10px 12px;border-radius:8px;font-size:.88rem;margin-bottom:18px;" role="status">Contraseña actualizada. Ya puedes iniciar sesión.</div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="post" action="login" autocomplete="on" id="formIngresar">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="field">
                <label for="usuario">Usuario</label>
                <input type="text" id="usuario" name="usuario" value="<?= htmlspecialchars($usuario, ENT_QUOTES, 'UTF-8') ?>" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Contraseña</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
                <button type="button" class="toggle" id="togglePassword" aria-label="Mostrar contraseña" aria-controls="password" aria-pressed="false">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                        <circle cx="12" cy="12" r="3"/>
                        <path class="ojo-tachado" d="m3 3 18 18"/>
                    </svg>
                </button>
            </div>
            <label class="recordar">
                <input type="checkbox" name="recordar" value="1" <?= isset($_POST['recordar']) ? 'checked' : '' ?>>
                Mantener la sesión iniciada durante 3 meses
            </label>
            <button type="submit" class="submit">Ingresar</button>
        </form>
        <!-- <p style="text-align:center;margin-top:16px;font-size:.88rem;"><a href="recuperar_password" onclick="this.href='recuperar_password?correo='+encodeURIComponent(document.getElementById('usuario').value);" style="color:#2c6f94;text-decoration:none;">¿Olvidaste tu contraseña?</a></p> -->
         
        <footer>&copy; <?= date('Y') ?> SIM</footer>
    </main>
    <script>
        const formIngresar = document.getElementById('formIngresar');
        const btnIngresar = formIngresar.querySelector('button[type="submit"]');
        let ingresando = false;

        formIngresar.addEventListener('submit', function (event) {
            if (ingresando) {
                event.preventDefault();
                return;
            }
            ingresando = true;
            btnIngresar.disabled = true;
            btnIngresar.textContent = 'Ingresando...';
            formIngresar.setAttribute('aria-busy', 'true');
        });

        window.addEventListener('pageshow', function () {
            ingresando = false;
            btnIngresar.disabled = false;
            btnIngresar.textContent = 'Ingresar';
            formIngresar.removeAttribute('aria-busy');
        });

        document.getElementById('togglePassword').addEventListener('click', function () {
            const password = document.getElementById('password');
            const mostrar = password.type === 'password';
            password.type = mostrar ? 'text' : 'password';
            this.setAttribute('aria-pressed', String(mostrar));
            this.setAttribute('aria-label', mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    </script>
</body>
</html>
