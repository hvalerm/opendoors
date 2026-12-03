<?php
require_once __DIR__ . '/../../../../util/BaseDatos/conexion_mysql.php';

define('DB_NAME_OPENDOORS', getenv('DB_NAME_OPENDOORS'));

function getOpenDoorsPDO(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $conexion = crearConexionPDO(DB_NAME_OPENDOORS, '+00:00');
        $conexion->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo = $conexion;
    }
    return $pdo;
}

function getOpenDoorsMySQLi(): mysqli
{
    static $mysqli = null;
    if ($mysqli === null) {
        $conexion = crearConexionMySQLi(DB_NAME_OPENDOORS, '+00:00');
        $conexion->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $mysqli = $conexion;
    }
    return $mysqli;
}

function validarLicenciaOpenDoors(PDO $pdo, int $idEmpresa): void
{
    $stmt = $pdo->prepare('CALL sp_od_validar_licencia(?)');
    $stmt->execute([$idEmpresa]);
    $stmt->closeCursor();
}
