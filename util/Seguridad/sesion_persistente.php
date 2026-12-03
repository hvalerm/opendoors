<?php
const COOKIE_SESION_PERSISTENTE = 'sim_recordar';

function vencimientoSesionPersistente(): int
{
    $ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $destino = $ahora->modify('first day of +3 months');
    return $destino->setDate((int) $destino->format('Y'), (int) $destino->format('m'),
        min((int) $ahora->format('d'), (int) $destino->format('t')))->getTimestamp();
}

function cookieSesionPersistente(string $valor, int $vence): void
{
    if (!setcookie(COOKIE_SESION_PERSISTENTE, $valor, [
        'expires' => $vence, 'path' => '/', 'secure' => esHttps(),
        'httponly' => true, 'samesite' => 'Lax',
    ])) {
        throw new RuntimeException('No se pudo enviar la cookie de sesión persistente.');
    }
}

function eliminarSesionPersistenteVencida(PDO $pdo, string $selector, int $idCuenta, int $ahora): void
{
    $pdo->prepare('DELETE FROM v_emp_sesiones_persistentes WHERE selector = ? AND idCuenta = ? AND vence <= ?')
        ->execute([$selector, $idCuenta, $ahora]);
}

function crearSesionPersistente(PDO $pdo, int $idCuenta): string
{
    $selector = bin2hex(random_bytes(16));
    $validador = bin2hex(random_bytes(32));
    $vence = vencimientoSesionPersistente();
    $pdo->prepare('DELETE FROM v_emp_sesiones_persistentes WHERE idCuenta = ? AND vence <= ?')->execute([$idCuenta, time()]);
    $pdo->prepare('INSERT INTO v_emp_sesiones_persistentes (selector, validadorHash, idCuenta, vence, csrf) VALUES (?, ?, ?, ?, ?)')
        ->execute([$selector, hash('sha256', $validador), $idCuenta, $vence, $_SESSION['csrf']]);
    try {
        cookieSesionPersistente($selector . ':' . $validador, $vence);
    } catch (RuntimeException $e) {
        $pdo->prepare('DELETE FROM v_emp_sesiones_persistentes WHERE selector = ?')->execute([$selector]);
        throw $e;
    }
    return $selector;
}

function restaurarSesionPersistente(PDO $pdo): bool
{
    $cookie = $_COOKIE[COOKIE_SESION_PERSISTENTE] ?? '';
    if (!is_string($cookie) || !preg_match('/\A([a-f0-9]{32}):([a-f0-9]{64})\z/', $cookie, $partes)) {
        return false;
    }
    $consulta = $pdo->prepare(
        'SELECT s.*, c.nombreCuenta, c.correoCuenta, c.habilitado, c.versionSesion
         FROM v_emp_sesiones_persistentes s INNER JOIN v_emp_cuentas c ON c.idCuenta = s.idCuenta
         WHERE s.selector = ?'
    );
    $consulta->execute([$partes[1]]);
    $registro = $consulta->fetch(PDO::FETCH_ASSOC);
    $ahora = time();
    if ($registro && (int) $registro['vence'] <= $ahora) {
        eliminarSesionPersistenteVencida($pdo, $partes[1], (int) $registro['idCuenta'], $ahora);
    }
    if (!$registro || (int) $registro['vence'] <= $ahora) {
        cookieSesionPersistente('', time() - 3600);
        return false;
    }
    $hash = hash('sha256', $partes[2]);
    $actual = hash_equals($registro['validadorHash'], $hash);
    $anterior = $registro['anteriorHash'] !== null && (int) $registro['anteriorHasta'] >= time()
        && hash_equals($registro['anteriorHash'], $hash);
    if (!$actual && !$anterior) {
        return false;
    }
    $vinculos = empresasCuenta($pdo, (int) $registro['idCuenta']);
    $empresas = empresasHabilitadasCuenta($vinculos);
    if (!(bool) $registro['habilitado'] || ($vinculos && !$empresas)) {
        $pdo->prepare('DELETE FROM v_emp_sesiones_persistentes WHERE selector = ?')->execute([$partes[1]]);
        cookieSesionPersistente('', time() - 3600);
        return false;
    }
    if ($actual) {
        $nuevo = bin2hex(random_bytes(32));
        $rotar = $pdo->prepare(
            'UPDATE v_emp_sesiones_persistentes SET validadorHash = ?, anteriorHash = ?, anteriorHasta = ?
             WHERE selector = ? AND validadorHash = ? AND vence > ?'
        );
        $rotar->execute([hash('sha256', $nuevo), $hash, time() + 30, $partes[1], $hash, time()]);
        if ($rotar->rowCount() === 1) {
            cookieSesionPersistente($partes[1] . ':' . $nuevo, (int) $registro['vence']);
        } else {
            // Una solicitud paralela pudo rotar el mismo validador.
            $consulta->execute([$partes[1]]);
            $actualizado = $consulta->fetch(PDO::FETCH_ASSOC);
            $ahora = time();
            if ($actualizado && (int) $actualizado['vence'] <= $ahora) {
                eliminarSesionPersistenteVencida($pdo, $partes[1], (int) $actualizado['idCuenta'], $ahora);
                cookieSesionPersistente('', $ahora - 3600);
                return false;
            }
            if (!$actualizado || $actualizado['anteriorHash'] === null || (int) $actualizado['anteriorHasta'] < $ahora
                || !hash_equals($actualizado['anteriorHash'], $hash)) {
                return false;
            }
        }
    }
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('No se pudo renovar la sesión.');
    }
    $_SESSION = [
        'usuario_id' => $registro['idCuenta'],
        'version_sesion' => (int) $registro['versionSesion'],
        'nombre' => trim((string) $registro['nombreCuenta']) ?: $registro['correoCuenta'],
        'ultima_actividad' => time(),
        'huella' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''),
        'csrf' => $registro['csrf'],
        'sesion_persistente' => $partes[1],
    ];
    if ($empresas) {
        $_SESSION['empresa_id'] = $empresas[0]['id_empresa'];
    }
    return true;
}

function revocarSesionPersistente(PDO $pdo): void
{
    $selector = $_SESSION['sesion_persistente'] ?? '';
    if (is_string($selector) && preg_match('/\A[a-f0-9]{32}\z/', $selector)) {
        $pdo->prepare('DELETE FROM v_emp_sesiones_persistentes WHERE selector = ? AND idCuenta = ?')
            ->execute([$selector, (int) ($_SESSION['usuario_id'] ?? 0)]);
    }
    cookieSesionPersistente('', time() - 3600);
    unset($_COOKIE[COOKIE_SESION_PERSISTENTE], $_SESSION['sesion_persistente']);
}
