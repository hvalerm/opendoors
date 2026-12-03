<?php
// php tests\licencias_opendoors.php <carpeta SQL> <puerto aislado>
// OD_TEST_USER/OD_TEST_PASSWORD: administrador del servidor LOCAL de pruebas.
// Requiere TLS para las conexiones reales PDO/MySQLi del proyecto.
// Crea y elimina exclusivamente sus bases y su cuenta de nombre aleatorio.
declare(strict_types=1);

$sqlRoot = $argv[1] ?? '';
$port = filter_var($argv[2] ?? '', FILTER_VALIDATE_INT);
if (!is_dir($sqlRoot) || !$port || $port < 1024 || $port > 65535) {
    throw new InvalidArgumentException('Indicar carpeta SQL y puerto del servidor local aislado.');
}
$admin = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4",
    getenv('OD_TEST_USER') ?: 'root', getenv('OD_TEST_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
$prefix = 'od_lic_test_' . bin2hex(random_bytes(5));
$central = $prefix . '_empresas';
$bases = [];
$userCreated = false;
$cacheDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix;
$checks = 0;
$user = $prefix;
$password = bin2hex(random_bytes(24));

function verificarLicencia(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}

function rechazarLicencia(callable $operation, array $codes): void
{
    try {
        $operation();
    } catch (PDOException $e) {
        verificarLicencia(in_array($e->errorInfo[1] ?? null, $codes, true),
            'Error inesperado: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('La operacion debio rechazarse.');
}

function normalizarEsquemasLicencias(string $sql, string $base, string $central): string
{
    return str_replace(
        ['opendoors_v2', 'opendoors_p', 'empresas.empresas', 'empresas.modulos',
            'empresas_p.empresas', 'empresas_p.modulos'],
        [$base, $base, "`$central`.empresas", "`$central`.modulos",
            "`$central`.empresas", "`$central`.modulos"],
        $sql
    );
}

function importarLicencias(PDO $pdo, string $sql, string $base, string $central): void
{
    $sql = normalizarEsquemasLicencias($sql, $base, $central);
    $delimiter = ';';
    $statement = '';
    foreach (preg_split('/\R/', $sql) as $line) {
        if (preg_match('/^\s*DELIMITER\s+(\S+)/', $line, $match)) {
            $delimiter = $match[1];
        } elseif (!preg_match('/^\s*(--|$)/', $line)) {
            $statement .= $line . "\n";
            if (str_ends_with(rtrim($statement), $delimiter)) {
                $pdo->exec(substr(rtrim($statement), 0, -strlen($delimiter)));
                $statement = '';
            }
        }
    }
    verificarLicencia(trim($statement) === '', 'Importacion incompleta.');
}

function consultarCacheLicencia(string $request): array
{
    $script = 'putenv("URL_BASE=http://localhost/OpenDoors_V2");'
        . 'ob_start(); session_start(["use_cookies"=>false,"cache_limiter"=>""]);'
        . 'register_shutdown_function(function () {'
        . ' if (session_status() === PHP_SESSION_NONE) session_start();'
        . ' session_destroy(); fwrite(STDERR, "HTTP:" . http_response_code()); });'
        . '$_SERVER["REQUEST_METHOD"]="GET";'
        . '$_GET=["estado"=>"1","id"=>"101","solicitud"=>' . var_export($request, true)
        . ',"confirmacion"=>"prueba"];'
        . '$_SESSION["confirmacion_apertura"]=["expira"=>time()+60,"clave"=>"prueba",'
        . '"id_local"=>101,"id_empresa"=>1,"id_solicitud"=>' . var_export($request, true) . '];'
        . 'require ' . var_export(dirname(__DIR__) . '/Modulos/OpenDoors/Nucleo/puertaAccionada.php', true) . ';';
    $process = proc_open([PHP_BINARY, '-r', $script], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo ejecutar el endpoint de prueba.');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    verificarLicencia(proc_close($process) === 0, 'Fallo el endpoint: ' . $errors);
    return [json_decode($output, true, 512, JSON_THROW_ON_ERROR), $errors];
}

try {
    $admin->exec("SET time_zone = '+00:00'");
    $admin->exec("CREATE DATABASE `$central`");
    $bases[] = $central;
    $admin->exec("CREATE TABLE `$central`.empresas (idEmpresa INT PRIMARY KEY)");
    $admin->exec("CREATE TABLE `$central`.modulos (
        idModulo INT PRIMARY KEY, nombreModulo VARCHAR(50), habilitado BOOLEAN NOT NULL)");
    $admin->exec("CREATE TABLE `$central`.empresas_modulos (
        idEmpresa INT, idModulo INT, habilitado BOOLEAN NOT NULL, licenciaExpira DATETIME NOT NULL,
        PRIMARY KEY (idEmpresa, idModulo))");
    $admin->exec("INSERT INTO `$central`.empresas VALUES (1), (2), (3)");
    $admin->exec("INSERT INTO `$central`.modulos VALUES (17, 'OpenDoors', 1)");
    $admin->exec("INSERT INTO `$central`.modulos VALUES (18, 'GESTALO', 1)");
    $admin->exec("INSERT INTO `$central`.empresas_modulos VALUES
        (1,17,1,UTC_TIMESTAMP() + INTERVAL 1 DAY), (2,17,1,UTC_TIMESTAMP() + INTERVAL 1 DAY)");
    $admin->exec("INSERT INTO `$central`.empresas_modulos VALUES (1,18,1,UTC_DATE())");
    $account = $admin->quote($user) . "@'127.0.0.1'";
    $admin->exec("CREATE USER $account IDENTIFIED BY " . $admin->quote($password));
    $userCreated = true;
    foreach (['modulos', 'empresas_modulos'] as $table) {
        $admin->exec("CREATE VIEW `$central`.`v_emp_$table` AS SELECT * FROM `$central`.`$table`");
        $admin->exec("GRANT SELECT ON `$central`.`v_emp_$table` TO $account");
    }
    $schema = file_get_contents($sqlRoot . '\\NuevasBD\\Produccion\\opendoors_prod.sql');
    $migration = file_get_contents($sqlRoot . '\\migrarOpenDoors.sql');
    $marker = '-- BEGIN CONTROL DE LICENCIA OPENDOORS';
    verificarLicencia(
        normalizarEsquemasLicencias(substr($schema, strpos($schema, $marker)), $prefix, $central)
            === normalizarEsquemasLicencias(substr($migration, strpos($migration, $marker)), $prefix, $central),
        'El esquema y la migracion deben tener el mismo control de licencia.');
    foreach (['nueva', 'migrada'] as $mode) {
        $base = $prefix . '_' . $mode;
        $admin->exec("CREATE DATABASE `$base`");
        $bases[] = $base;
        $admin->exec("USE `$base`");
        $admin->exec("UPDATE `$central`.modulos SET habilitado = 1");
        $admin->exec("UPDATE `$central`.empresas_modulos
            SET habilitado = 1, licenciaExpira = UTC_TIMESTAMP() + INTERVAL 1 DAY");
        importarLicencias($admin, $mode === 'nueva' ? $schema : substr($schema, 0, strpos($schema, $marker)),
            $base, $central);
        $admin->exec('INSERT INTO empresas VALUES (1), (2), (3)');
        if ($mode === 'migrada') {
            $admin->exec("INSERT INTO locales (idLocal, nombreLocal, direccionLocal, idEmpresa)
                VALUES (9, 'Preexistente', 'Calle', 1)");
            importarLicencias($admin, $migration, $base, $central);
            importarLicencias($admin, $migration, $base, $central);
            verificarLicencia((int) $admin->query('SELECT COUNT(*) FROM locales WHERE idLocal=9')->fetchColumn() === 1,
                'La migracion debe conservar datos y admitir reejecucion.');
        }
        $tables = ['empresas', 'accesos', 'locales', 'microcontroladores',
            'logs_accesos', 'logs_empresas', 'logs_locales', 'logs_microcontroladores', 'logs_general'];
        foreach ($tables as $table) {
            $permissions = in_array($table, ['accesos', 'locales', 'microcontroladores'], true)
                ? 'SELECT, INSERT, UPDATE, DELETE' : 'SELECT';
            $admin->exec("GRANT $permissions ON `$base`.`v_od_$table` TO $account");
        }
        $admin->exec("GRANT EXECUTE ON PROCEDURE `$base`.sp_od_validar_licencia TO $account");
        $app = new PDO("mysql:host=127.0.0.1;port=$port;dbname=$base;charset=utf8mb4", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $app->exec("SET time_zone = '+00:00'");
        $app->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        foreach ($tables as $table) {
            foreach (["SELECT * FROM `$table`", "INSERT INTO `$table` () VALUES ()",
                "UPDATE `$table` SET idEmpresa=1", "DELETE FROM `$table`"] as $query) {
                rechazarLicencia(fn() => $app->exec($query), [1142, 1143]);
            }
        }
        rechazarLicencia(fn() => $app->exec('DELETE FROM v_od_logs_general'), [1142, 1143]);
        rechazarLicencia(fn() => $app->exec('DELETE FROM v_od_empresas'), [1142, 1143]);
        $app->exec("INSERT INTO v_od_locales (idLocal,nombreLocal,direccionLocal,idEmpresa)
            VALUES (101,'Local uno','Calle',1), (102,'Local dos','Calle',2)");
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_microcontroladores WHERE idLocal IN (101,102)')
            ->fetchColumn() === 2, 'Debe funcionar la creacion automatica de microcontroladores.');
        $app->exec("INSERT INTO v_od_accesos (activoDesde,activoHasta,idLocal,idEmpresa,token)
            VALUES (UTC_TIMESTAMP(),UTC_TIMESTAMP() + INTERVAL 1 HOUR,101,1,'PruebaLicencia')");
        $accessId = (int) $app->lastInsertId();
        verificarLicencia($accessId > 0, 'Se debe conservar lastInsertId al insertar en una vista.');
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_logs_general WHERE idEmpresa=1')
            ->fetchColumn() >= 3, 'Los triggers de auditoria deben conservarse.');
        $update = $app->prepare('UPDATE v_od_accesos SET habilitado = 0 WHERE idAcceso = ?');
        $update->execute([$accessId]);
        verificarLicencia($update->rowCount() === 1, 'Se debe conservar rowCount.');

        $frozen = time();
        $admin->exec("SET timestamp = $frozen");
        $app->exec("SET timestamp = $frozen");
        $admin->exec("UPDATE `$central`.empresas_modulos
            SET licenciaExpira=UTC_TIMESTAMP() + INTERVAL 1 SECOND WHERE idEmpresa=1");
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales WHERE idLocal=101')
            ->fetchColumn() === 1, 'Una licencia un segundo futura debe permitir el uso.');
        foreach (['asignacion', 'vencida', 'igual', 'global', 'sin_asignacion'] as $reason) {
            $admin->exec("UPDATE `$central`.modulos SET habilitado = 1");
            $admin->exec("REPLACE INTO `$central`.empresas_modulos VALUES
                (1,17,1,UTC_TIMESTAMP() + INTERVAL 1 DAY)");
            if ($reason === 'asignacion') {
                $admin->exec("UPDATE `$central`.empresas_modulos SET habilitado=0 WHERE idEmpresa=1");
            } elseif ($reason === 'vencida') {
                $admin->exec("UPDATE `$central`.empresas_modulos
                    SET licenciaExpira=UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE idEmpresa=1");
            } elseif ($reason === 'igual') {
                $admin->exec("UPDATE `$central`.empresas_modulos SET licenciaExpira=UTC_TIMESTAMP() WHERE idEmpresa=1");
            } elseif ($reason === 'global') {
                $admin->exec("UPDATE `$central`.modulos SET habilitado=0");
            } else {
                $admin->exec("DELETE FROM `$central`.empresas_modulos WHERE idEmpresa=1");
            }
            foreach ($tables as $table) {
                verificarLicencia((int) $app->query("SELECT COUNT(*) FROM v_od_$table WHERE idEmpresa=1")
                    ->fetchColumn() === 0, "$reason debe ocultar $table.");
            }
            rechazarLicencia(fn() => $app->query('CALL sp_od_validar_licencia(1)'), [1644]);
            rechazarLicencia(fn() => $app->exec("INSERT INTO v_od_locales (nombreLocal,direccionLocal,idEmpresa)
                VALUES ('Rechazado','Calle',1)"), [1644, 1369]);
            verificarLicencia($app->exec('UPDATE v_od_locales SET accionar=1 WHERE idLocal=101') === 0
                && $app->exec('DELETE FROM v_od_locales WHERE idLocal=101') === 0,
                'Las filas ocultas no deben poder modificarse ni eliminarse.');
            foreach (['locales' => 'idLocal=101', 'accesos' => "idAcceso=$accessId",
                'microcontroladores' => 'idLocal=101'] as $table => $where) {
                rechazarLicencia(fn() => $admin->exec("UPDATE $table SET habilitado=0 WHERE $where"), [1644]);
                rechazarLicencia(fn() => $admin->exec("DELETE FROM $table WHERE $where"), [1644]);
            }
            foreach (["INSERT INTO locales (nombreLocal,direccionLocal,idEmpresa) VALUES ('No','Calle',1)",
                "INSERT INTO accesos (activoDesde,activoHasta,idLocal,idEmpresa,token)
                    VALUES (UTC_TIMESTAMP(),UTC_TIMESTAMP(),101,1,'NoPermitido')",
                'INSERT INTO microcontroladores (idLocal,idEmpresa) VALUES (101,1)'] as $query) {
                rechazarLicencia(fn() => $admin->exec($query), [1644]);
            }
            verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales WHERE idEmpresa=2')
                ->fetchColumn() === ($reason === 'global' ? 0 : 1),
                'No debe bloquearse otra empresa con licencia vigente.');
        }
        $admin->exec("REPLACE INTO `$central`.empresas_modulos VALUES
            (1,17,1,UTC_TIMESTAMP() + INTERVAL 1 DAY)");
        // Una revocacion debe verse en la siguiente sentencia de la transaccion.
        $app->beginTransaction();
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales WHERE idLocal=101')
            ->fetchColumn() === 1, 'Debe recuperar el acceso al renovar.');
        $admin->exec("UPDATE `$central`.empresas_modulos SET habilitado=0 WHERE idEmpresa=1");
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales WHERE idLocal=101')
            ->fetchColumn() === 0, 'La transaccion no debe reutilizar una licencia revocada.');
        $app->rollBack();
        $admin->exec("UPDATE `$central`.empresas_modulos SET habilitado=1 WHERE idEmpresa=1");
        $app->exec("SET time_zone = '-05:00'");
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales WHERE idLocal=101')
            ->fetchColumn() === 1, 'Las vistas deben comparar siempre en UTC.');
        $app->exec("SET time_zone = '+00:00'");
        $app->exec('UPDATE v_od_microcontroladores SET cantidadAperturasFallidas=0
            WHERE idEmpresa=1 AND idLocal IN
            (SELECT idLocal FROM v_od_locales WHERE idEmpresa=1 AND eliminado=0)');
        verificarLicencia((int) $app->query('SELECT COUNT(*) AS total FROM v_od_accesos a
            INNER JOIN v_od_locales l ON l.idLocal=a.idLocal AND l.idEmpresa=a.idEmpresa
            LEFT JOIN v_od_locales pendiente ON pendiente.aperturaIdAcceso=a.idAcceso
            WHERE a.idEmpresa=1')->fetchColumn() === 1,
            'Deben funcionar los joins y subconsultas usados por la aplicacion.');
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales l WHERE l.idEmpresa=1
            AND NOT EXISTS (SELECT 1 FROM v_od_microcontroladores m
                WHERE m.idLocal=l.idLocal AND m.idEmpresa=l.idEmpresa)')->fetchColumn() === 0,
            'Deben funcionar las consultas de resumen sobre vistas.');
        if ($mode === 'nueva') {
            foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port, 'DB_USER' => $user,
                'DB_PASS' => $password, 'DB_NAME_OPENDOORS' => $base, 'DB_NAME_EMPRESAS' => $central,
                'OPENDOORS_SEGUIMIENTO_DIR' => $cacheDirectory] as $name => $value) {
                putenv("$name=$value");
            }
            require_once dirname(__DIR__) . '/Modulos/OpenDoors/Nucleo/util/aperturas.php';
            require_once dirname(__DIR__) . '/util/Seguridad/modulos.php';
            $host = getOpenDoorsPDO();
            verificarLicencia($host->query('SELECT @@tx_isolation')->fetchColumn() === 'READ-COMMITTED',
                'La conexion real debe usar READ COMMITTED.');
            validarLicenciaOpenDoors($host, 1);
            verificarLicencia(moduloDisponible(1, 'OpenDoors'), 'El panel debe reconocer una licencia vigente.');
            $admin->exec("REPLACE INTO `$central`.empresas_modulos VALUES (1,18,1,UTC_DATE())");
            verificarLicencia(moduloDisponible(1, 'GESTALO'), 'Otros modulos deben conservar su politica por fecha.');
            $admin->exec("UPDATE `$central`.empresas_modulos
                SET licenciaExpira=UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE idEmpresa=1 AND idModulo=17");
            verificarLicencia(!moduloDisponible(1, 'OpenDoors'), 'El panel no debe conceder todo el dia de vencimiento.');
            $admin->exec("UPDATE `$central`.empresas_modulos
                SET licenciaExpira=UTC_TIMESTAMP() + INTERVAL 1 DAY WHERE idEmpresa=1 AND idModulo=17");
            $host->beginTransaction();
            $request = emitirSolicitudApertura($host, 101, 1, $accessId);
            $host->commit();
            publicarEstadoTemporal(101, 1, $request, 'pendiente', 1, 30);
            [$cached, $status] = consultarCacheLicencia($request);
            verificarLicencia(($cached['estado'] ?? null) === 'pendiente',
                'La cache debe funcionar con licencia vigente.');
            $admin->exec("UPDATE `$central`.empresas_modulos SET habilitado=0 WHERE idEmpresa=1");
            verificarLicencia(!moduloDisponible(1, 'OpenDoors'), 'El panel debe bloquear la asignacion deshabilitada.');
            [$cached, $status] = consultarCacheLicencia($request);
            verificarLicencia($cached === ['error' => 'licencia'] && str_contains($status, 'HTTP:403'),
                'La cache no debe evitar el bloqueo y debe responder JSON con HTTP 403.');
            $host->beginTransaction();
            rechazarLicencia(fn() => bloquearLocalApertura($host, 101, 1), [1644]);
            $host->rollBack();
            verificarLicencia($admin->query('SELECT aperturaEstado FROM locales WHERE idLocal=101')
                ->fetchColumn() === 'pendiente', 'No debe finalizar una apertura sin licencia.');
            $admin->exec("UPDATE `$central`.empresas_modulos SET habilitado=1 WHERE idEmpresa=1");
            $host->beginTransaction();
            $local = bloquearLocalApertura($host, 101, 1);
            $solicitud = reconciliarSolicitudApertura($host, $local, ahoraAperturas($host));
            finalizarSolicitudApertura($host, $solicitud, ResultadoApertura::Exitosa, ahoraAperturas($host));
            $host->commit();
            verificarLicencia((int) $app->query("SELECT ejecutado FROM v_od_accesos WHERE idAcceso=$accessId")
                ->fetchColumn() === 1, 'Debe completar aperturas con licencia vigente.');
            verificarLicencia((int) $app->query('SELECT cantidadAperturasExitosas FROM v_od_microcontroladores WHERE idLocal=101')
                ->fetchColumn() === 1, 'Debe actualizar contadores mediante vistas.');
        }
        $app->exec('DELETE FROM v_od_accesos');
        $app->exec('DELETE FROM v_od_microcontroladores');
        $app->exec('DELETE FROM v_od_locales');
        verificarLicencia((int) $app->query('SELECT COUNT(*) FROM v_od_locales')->fetchColumn() === 0,
            'Debe permitir DELETE con licencia vigente y sin dependencias.');
    }
    echo "OK: $checks comprobaciones de licencias, permisos, migracion y aperturas.\n";
} finally {
    if (isset($host) && $host->inTransaction()) {
        $host->rollBack();
    }
    if (isset($app) && $app->inTransaction()) {
        $app->rollBack();
    }
    if ($userCreated) {
        $admin->exec("DROP USER " . $admin->quote($user) . "@'127.0.0.1'");
    }
    foreach (array_reverse($bases) as $base) {
        $admin->exec("DROP DATABASE `$base`");
    }
    if (isset($request)) {
        $cache = $cacheDirectory . DIRECTORY_SEPARATOR . 'estado-' . $request . '.json';
        if (is_file($cache) && !unlink($cache)) {
            throw new RuntimeException('No se pudo limpiar el estado temporal de prueba.');
        }
    }
    if (is_dir($cacheDirectory) && !rmdir($cacheDirectory)) {
        throw new RuntimeException('No se pudo limpiar el directorio temporal de prueba.');
    }
}
