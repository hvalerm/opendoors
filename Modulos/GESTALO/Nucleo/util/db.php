<?php
require_once __DIR__ . '/../../../../util/BaseDatos/conexion_mysql.php';

define('DB_NAME_GESTALO', getenv('DB_NAME_GESTALO'));

function getGestaloPDO(): PDO
{
    static $pdo = null;
    return $pdo ??= crearConexionPDO(DB_NAME_GESTALO, '+00:00');
}
