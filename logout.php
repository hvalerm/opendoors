<?php
require_once __DIR__ . '/util/Seguridad/verificar.php';

// Solo por POST con token CSRF, para que otro sitio no pueda cerrar la sesión
iniciarSesionSegura();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_SESSION['usuario_id'])
    && !empty($_COOKIE[COOKIE_SESION_PERSISTENTE])) {
    haySesionActiva();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['csrf'])
    && is_string($_POST['csrf'] ?? null) && hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
    try {
        if (!empty($_SESSION['sesion_persistente'])) {
            require_once __DIR__ . '/util/BaseDatos/db.php';
            revocarSesionPersistente(getPDO());
        } else {
            cookieSesionPersistente('', time() - 3600);
        }
    } catch (PDOException | RuntimeException $e) {
        error_log('No se pudo cerrar la sesión persistente: ' . $e->getMessage());
        http_response_code(503);
        exit('No se pudo cerrar la sesión. Inténtalo más tarde.');
    }
    cerrarSesion();
}
header('Location: login');
exit;
