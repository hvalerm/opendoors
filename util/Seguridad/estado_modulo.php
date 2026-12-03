<?php
require_once __DIR__ . '/../BaseDatos/db.php';
require_once __DIR__ . '/../Soporte/contacto.php';

function moduloHabilitadoGlobal(string $nombreModulo): bool
{
    $stmt = getPDO()->query('SELECT nombreModulo FROM v_emp_modulos WHERE habilitado = 1');
    return in_array($nombreModulo, $stmt->fetchAll(PDO::FETCH_COLUMN), true);
}

function avisoModuloDeshabilitado(?string $telefono): string
{
    $html = '<p role="alert">El módulo ha sido deshabilitado y no se puede usar. '
        . 'Ante cualquier inconveniente, comunícate con soporte.</p>';
    return $html . ($telefono !== null
        ? '<p><a href="https://wa.me/' . htmlspecialchars($telefono, ENT_QUOTES, 'UTF-8')
            . '" target="_blank" rel="noopener">Contactar a soporte por WhatsApp</a></p>'
        : '<p>El contacto de WhatsApp de soporte no está disponible por el momento.</p>');
}

function requerirModuloGlobal(string $nombreModulo, bool $json = false): void
{
    try {
        if (moduloHabilitadoGlobal($nombreModulo)) {
            return;
        }
        $telefono = obtenerTelefonoSoporte(getPDO());
    } catch (PDOException $e) {
        error_log('No se pudo validar la habilitación global del módulo: ' . $e->getMessage());
        http_response_code(503);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => false, 'valido' => false, 'mensaje' => 'No se pudo validar el módulo. Inténtalo más tarde.'], JSON_UNESCAPED_UNICODE));
        }
        exit('No se pudo validar el módulo. Inténtalo más tarde.');
    }
    http_response_code(403);
    header('Cache-Control: no-store');
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode([
            'ok' => false, 'valido' => false, 'error' => 'modulo_deshabilitado',
            'mensaje' => 'El módulo ha sido deshabilitado y no se puede usar. Ante cualquier inconveniente, comunícate con soporte.',
            'soporte' => $telefono !== null ? 'https://wa.me/' . $telefono : null,
        ], JSON_UNESCAPED_UNICODE));
    }
    header('Content-Type: text/html; charset=utf-8');
    exit('<!DOCTYPE html><html lang="es"><meta charset="utf-8"><title>Módulo deshabilitado</title><body>'
        . avisoModuloDeshabilitado($telefono) . '</body></html>');
}
