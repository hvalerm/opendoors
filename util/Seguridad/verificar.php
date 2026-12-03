<?php
// Verificación de la sesión del usuario.
// Uso: require_once __DIR__ . '/../util/Seguridad/verificar.php'; requerirSesion();

const SESION_INACTIVIDAD_MAX = 1800; // 30 minutos
require_once __DIR__ . '/../Configuracion/DatosWeb.php';
define('URL_BASE', $urlBase);
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/sesion_persistente.php';

function empresasCuenta(PDO $pdo, int $idCuenta): array
{
    $stmt = $pdo->prepare(
        'SELECT ec.idEmpresa AS id_empresa, e.nombreEmpresa AS nombre_empresa,
                e.habilitado AS empresa_habilitada, c.habilitado AS cuenta_habilitada,
                ec.habilitado AS vinculo_habilitado
         FROM v_emp_empresas_cuentas ec
         INNER JOIN v_emp_empresas e ON e.idEmpresa = ec.idEmpresa
         INNER JOIN v_emp_cuentas c ON c.idCuenta = ec.idCuenta
         WHERE ec.idCuenta = ?
         ORDER BY e.nombreEmpresa, ec.idEmpresa'
    );
    $stmt->execute([$idCuenta]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function empresasHabilitadasCuenta(array $vinculos): array
{
    return array_values(array_filter($vinculos, fn(array $empresa): bool =>
        (bool) $empresa['cuenta_habilitada'] && (bool) $empresa['empresa_habilitada']
        && (bool) $empresa['vinculo_habilitado']));
}

function empresaUnicaCuenta(PDO $pdo, int $idCuenta): array
{
    $empresas = empresasCuenta($pdo, $idCuenta);
    if (count($empresas) > 1) {
        throw new DomainException('Se requiere una cuenta vinculada a una sola empresa para este registro.');
    }
    if (!$empresas) {
        throw new DomainException('La cuenta no tiene una empresa vinculada. Contacta al administrador.');
    }
    $empresa = $empresas[0];
    if (!$empresa['cuenta_habilitada'] || !$empresa['empresa_habilitada'] || !$empresa['vinculo_habilitado']) {
        throw new DomainException('La cuenta o su empresa está deshabilitada. Contacta al administrador.');
    }
    return $empresa;
}

function empresaVinculadaCuenta(PDO $pdo, int $idCuenta, int $idEmpresa): array
{
    foreach (empresasCuenta($pdo, $idCuenta) as $empresa) {
        if ((int) $empresa['id_empresa'] === $idEmpresa) {
            if (!$empresa['cuenta_habilitada'] || !$empresa['empresa_habilitada'] || !$empresa['vinculo_habilitado']) {
                throw new DomainException('La cuenta o su empresa está deshabilitada. Contacta al administrador.');
            }
            return $empresa;
        }
    }
    throw new DomainException('La cuenta no tiene esta empresa vinculada.');
}

function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'secure'   => esHttps(),
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function haySesionActiva(bool $registrarActividad = true): bool
{
    iniciarSesionSegura();

    $ahora = time();
    if (!empty($_SESSION['usuario_id']) && isset($_SESSION['ultima_actividad'])
        && ($ahora - $_SESSION['ultima_actividad']) > SESION_INACTIVIDAD_MAX) {
        if (empty($_SESSION['sesion_persistente'])) {
            cerrarSesion();
            return false;
        }
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            error_log('No se pudo renovar la sesión inactiva.');
            http_response_code(503);
            exit('No se pudo validar la sesión. Inténtalo más tarde.');
        }
    }
    if (empty($_SESSION['usuario_id'])) {
        if (empty($_COOKIE[COOKIE_SESION_PERSISTENTE])) {
            return false;
        }
        try {
            require_once __DIR__ . '/../BaseDatos/db.php';
            if (!restaurarSesionPersistente(getPDO())) {
                return false;
            }
        } catch (PDOException | RuntimeException $e) {
            error_log('No se pudo restaurar la sesión persistente: ' . $e->getMessage());
            http_response_code(503);
            exit('No se pudo validar la sesión. Inténtalo más tarde.');
        }
    }
    if ($registrarActividad) {
        $_SESSION['ultima_actividad'] = $ahora;
    }

    // Evita el robo de sesión cambiando de navegador
    $huella = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!isset($_SESSION['huella'])) {
        $_SESSION['huella'] = $huella;
    } elseif (!hash_equals($_SESSION['huella'], $huella)) {
        if (!empty($_SESSION['sesion_persistente'])) {
            try {
                require_once __DIR__ . '/../BaseDatos/db.php';
                revocarSesionPersistente(getPDO());
            } catch (PDOException | RuntimeException $e) {
                error_log('No se pudo revocar la sesión persistente: ' . $e->getMessage());
                http_response_code(503);
                exit('No se pudo validar la sesión. Inténtalo más tarde.');
            }
        }
        cerrarSesion();
        return false;
    }

    try {
        require_once __DIR__ . '/../BaseDatos/db.php';
        $pdo = getPDO();
        $stmt = $pdo->prepare('SELECT versionSesion FROM v_emp_cuentas WHERE idCuenta = ? AND habilitado = 1');
        $stmt->execute([(int) $_SESSION['usuario_id']]);
        $versionActual = $stmt->fetchColumn();
        $versionSesion = $_SESSION['version_sesion'] ?? null;
        if ($versionActual === false || !is_int($versionSesion) || (string) $versionActual !== (string) $versionSesion) {
            throw new DomainException('Las sesiones de esta cuenta fueron revocadas. Inicia sesión nuevamente.');
        }
        if (!empty($_SESSION['sesion_persistente'])) {
            $stmt = $pdo->prepare('SELECT 1 FROM v_emp_sesiones_persistentes WHERE selector = ? AND idCuenta = ? AND vence > ?');
            $stmt->execute([$_SESSION['sesion_persistente'], (int) $_SESSION['usuario_id'], $ahora]);
            if (!$stmt->fetchColumn()) {
                eliminarSesionPersistenteVencida($pdo, $_SESSION['sesion_persistente'], (int) $_SESSION['usuario_id'], $ahora);
                cookieSesionPersistente('', time() - 3600);
                cerrarSesion();
                return false;
            }
        }
        $vinculos = empresasCuenta($pdo, (int) $_SESSION['usuario_id']);
        $empresas = empresasHabilitadasCuenta($vinculos);
        if ($vinculos && !$empresas) {
            throw new DomainException('La cuenta no tiene una empresa vinculada y habilitada.');
        }
        $empresa = $empresas[0] ?? null;
        foreach ($empresas as $vinculo) {
            if ((int) $vinculo['id_empresa'] === (int) ($_SESSION['empresa_id'] ?? 0)) {
                $empresa = $vinculo;
                break;
            }
        }
    } catch (DomainException $e) {
        error_log('Sesión invalidada: ' . $e->getMessage());
        if (!empty($_SESSION['sesion_persistente'])) {
            try {
                revocarSesionPersistente($pdo);
            } catch (PDOException | RuntimeException $error) {
                error_log('No se pudo revocar la sesión persistente: ' . $error->getMessage());
                http_response_code(503);
                exit('No se pudo validar la sesión. Inténtalo más tarde.');
            }
        }
        cerrarSesion();
        return false;
    } catch (PDOException | RuntimeException $e) {
        error_log('No se pudo validar la empresa de la sesión: ' . $e->getMessage());
        http_response_code(503);
        exit('No se pudo validar la sesión. Inténtalo más tarde.');
    }
    if ($empresa === null) {
        unset($_SESSION['empresa_id'], $_SESSION['empresa_nombre']);
    } else {
        $_SESSION['empresa_id'] = $empresa['id_empresa'];
        $_SESSION['empresa_nombre'] = $empresa['nombre_empresa'];
    }
    return true;
}

function requerirSesion(): void
{
    if (!haySesionActiva()) {
        iniciarSesionSegura();
        $_SESSION['sesion_expirada'] = true;
        header('Location: ' . URL_BASE . '/');
        exit;
    }
}

function usuarioActual(): ?array
{
    if (!haySesionActiva()) {
        return null;
    }
    return [
        'id'     => $_SESSION['usuario_id'],
        'nombre' => $_SESSION['nombre'] ?? '',
    ];
}

function cerrarSesion(): void
{
    iniciarSesionSegura();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
