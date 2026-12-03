<?php
// php tests\empresas_vistas.php <carpeta SQL> <puerto local aislado con TLS>
// OD_TEST_USER/OD_TEST_PASSWORD: administrador local. Solo elimina sus bases/cuenta aleatorias.
declare(strict_types=1);

$sqlRoot = $argv[1] ?? '';
$port = filter_var($argv[2] ?? '', FILTER_VALIDATE_INT);
if (!is_dir($sqlRoot) || !$port || $port < 1024 || $port > 65535) {
    throw new InvalidArgumentException('Indicar carpeta SQL y puerto local aislado.');
}
$admin = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4",
    getenv('OD_TEST_USER') ?: 'root', getenv('OD_TEST_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
$prefix = 'emp_test_' . bin2hex(random_bytes(5));
$user = $prefix;
$password = bin2hex(random_bytes(24));
$account = $admin->quote($user) . "@'127.0.0.1'";
$userCreated = false;
$bases = [];
$checks = 0;
$root = dirname(__DIR__);

function comprobarEmpresas(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}

function denegarEmpresas(callable $operation, array $codes = [1142, 1143]): void
{
    try {
        $operation();
    } catch (PDOException $e) {
        comprobarEmpresas(in_array($e->errorInfo[1] ?? null, $codes, true),
            'Error inesperado: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('La operacion debio rechazarse.');
}

function importarEmpresas(PDO $pdo, string $sql, string $base, string $doors, string $gestalo): void
{
    $sql = preg_replace('/^(CREATE DATABASE IF NOT EXISTS|USE) empresas(?:_p)?\b/m', '$1 `' . $base . '`', $sql);
    $sql = str_replace(['opendoors_v2.', 'gestalo.'], ["`$doors`.", "`$gestalo`."], $sql);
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
    comprobarEmpresas(trim($statement) === '', 'Importacion incompleta.');
}

function ejecutarEmpresas(string $code, array $post = [], array $session = []): array
{
    $script = 'ob_start(); putenv("URL_BASE=http://localhost/OpenDoors_V2");'
        . 'session_start(["use_cookies"=>false,"cache_limiter"=>""]);'
        . 'register_shutdown_function(function () {'
        . ' if (session_status() === PHP_SESSION_NONE) session_start();'
        . ' $meta=["status"=>http_response_code() ?: 200];'
        . ' foreach (["usuario_id","empresa_id","rec_cuenta","rec_sesiones_pendientes"] as $key)'
        . ' $meta[$key]=$_SESSION[$key] ?? null;'
        . ' session_destroy(); fwrite(STDERR, "\nEMP_META:" . json_encode($meta)); });'
        . '$_SERVER["REQUEST_METHOD"]=' . var_export($post ? 'POST' : 'GET', true) . ';'
        . '$_POST=' . var_export($post, true) . ';'
        . '$_SESSION=' . var_export($session, true) . ';'
        . $code;
    $process = proc_open([PHP_BINARY, '-r', $script], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo ejecutar PHP para la prueba.');
    }
    fclose($pipes[0]);
    $body = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    comprobarEmpresas(proc_close($process) === 0, 'Fallo la pagina: ' . $errors);
    comprobarEmpresas((bool) preg_match('/EMP_META:(\{[^\r\n]+\})/', $errors, $match),
        'La pagina no devolvio su resultado de prueba.');
    return [$body, json_decode($match[1], true, 512, JSON_THROW_ON_ERROR)];
}

try {
    $admin->exec("SET time_zone='+00:00'");
    $admin->exec("CREATE USER $account IDENTIFIED BY " . $admin->quote($password));
    $userCreated = true;
    $schema = file_get_contents($sqlRoot . '\\NuevasBD\\Produccion\\empresas_prod.sql');
    $production = file_get_contents($sqlRoot . '\\migrarEmpresas_prod.sql');
    $testing = file_get_contents($sqlRoot . '\\migrarEmpresas.sql');
    $marker = '-- BEGIN INTERFAZ EMPRESAS';
    $block = substr($schema, strpos($schema, $marker));
    comprobarEmpresas($block === substr($production, strpos($production, $marker))
        && $block === substr($testing, strpos($testing, $marker)),
        'Las dos migraciones y la instalacion nueva deben tener los mismos objetos.');
    $tables = ['empresas', 'cuentas', 'empresas_cuentas', 'modulos', 'empresas_modulos',
        'cargos', 'soporte', 'intentos_login', 'recuperacion_password', 'sesiones_persistentes',
        'logs_soporte', 'logs_cuentas', 'logs_empresas_cuentas', 'logs_modulos',
        'logs_empresas_modulos', 'logs_empresas', 'logs_cargos', 'logs_general'];
    foreach (['nueva', 'pruebas', 'produccion'] as $mode) {
        $base = $prefix . '_' . $mode;
        $doors = $base . '_doors';
        $gestalo = $base . '_gestalo';
        foreach ([$base, $doors, $gestalo] as $database) {
            $admin->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $bases[] = $database;
        }
        foreach ([$doors, $gestalo] as $module) {
            $admin->exec("CREATE TABLE `$module`.empresas (idEmpresa INT PRIMARY KEY)");
        }
        $admin->exec("USE `$base`");
        importarEmpresas($admin, $mode === 'nueva' ? $schema : substr($schema, 0, strpos($schema, $marker)),
            $base, $doors, $gestalo);
        $admin->exec("INSERT INTO empresas (idEmpresa,duenoEmpresa) VALUES
            (101,'Anfitrion prueba'),(102,'Segundo anfitrion')");
        if ($mode !== 'nueva') {
            $migration = $mode === 'pruebas' ? $testing : $production;
            importarEmpresas($admin, $migration, $base, $doors, $gestalo);
            importarEmpresas($admin, $migration, $base, $doors, $gestalo);
        }
        comprobarEmpresas((int) $admin->query('SELECT COUNT(*) FROM empresas')->fetchColumn() === 2,
            'Las migraciones deben conservar los datos existentes.');
        foreach ([$doors, $gestalo] as $module) {
            comprobarEmpresas((int) $admin->query("SELECT COUNT(*) FROM `$module`.empresas")->fetchColumn() === 2,
                'Se debe conservar la sincronizacion de empresas hacia cada modulo.');
        }
        preg_match_all('/^-- (GRANT [^\r\n]+);\r?$/m', $production, $grants);
        if (!$grants[1]) {
            throw new RuntimeException('Faltan las instrucciones de permisos de la migracion.');
        }
        foreach ($grants[1] as $grant) {
            $admin->exec(str_replace(['ON empresas.', "'usuario_app'@'host_app'"],
                ["ON `$base`.", $account], $grant));
        }
        $app = new PDO("mysql:host=127.0.0.1;port=$port;dbname=$base;charset=utf8mb4", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $app->exec("SET time_zone='+00:00'");
        foreach ($tables as $table) {
            $column = $admin->query("SHOW COLUMNS FROM `$table`")->fetchColumn();
            foreach (["SELECT * FROM `$table`", "INSERT INTO `$table` () VALUES ()",
                "UPDATE `$table` SET `$column`=`$column`", "DELETE FROM `$table`"] as $query) {
                denegarEmpresas(fn() => $app->exec($query));
            }
            if (str_starts_with($table, 'logs_')) {
                denegarEmpresas(fn() => $app->query("SELECT * FROM v_emp_$table"));
            }
        }
        foreach (['UPDATE v_emp_empresas SET habilitado=0',
            'DELETE FROM v_emp_empresas', 'UPDATE v_emp_cuentas SET habilitado=0',
            'DELETE FROM v_emp_cuentas', 'UPDATE v_emp_empresas_cuentas SET idCargo=2',
            'UPDATE v_emp_empresas_modulos SET habilitado=1', 'UPDATE v_emp_modulos SET habilitado=0',
            "UPDATE v_emp_soporte SET telefonoContacto='0'"] as $query) {
            denegarEmpresas(fn() => $app->exec($query));
        }
        foreach (['DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port, 'DB_USER' => $user,
            'DB_PASS' => $password, 'DB_NAME_EMPRESAS' => $base] as $key => $value) {
            putenv("$key=$value");
        }
        $startup = ' $idEmpresa=101; require ' . var_export($root . '/Startup/configuracionInicial.php', true) . ';';
        [$body, $meta] = ejecutarEmpresas($startup, [
            'csrf' => 'prueba', 'nombreEmpresa' => 'Empresa prueba', 'paisTelefono' => 'PE',
            'telefonoContacto' => '123456789', 'correoCuenta' => 'anfitrion@example.test',
            'ingreso' => 'automatico', 'pwd' => 'ClavePrueba123!', 'pwdConfirmacion' => 'ClavePrueba123!',
        ], ['startup_csrf' => 'prueba']);
        $id = (int) ($meta['usuario_id'] ?? 0);
        comprobarEmpresas($id > 0 && (int) $meta['empresa_id'] === 101,
            'La configuracion inicial debe crear la cuenta y vincularla mediante vistas.');
        comprobarEmpresas((int) $app->query('SELECT inicio FROM v_emp_empresas WHERE idEmpresa=101')->fetchColumn() === 0,
            'La configuracion inicial debe finalizar una sola vez.');
        $before = $app->query('SELECT nombreEmpresa FROM v_emp_empresas WHERE idEmpresa=101')->fetchColumn();
        $app->beginTransaction();
        $app->exec("UPDATE v_emp_empresas SET nombreEmpresa='Temporal' WHERE idEmpresa=101");
        $app->rollBack();
        comprobarEmpresas($app->query('SELECT nombreEmpresa FROM v_emp_empresas WHERE idEmpresa=101')->fetchColumn() === $before,
            'Las escrituras sobre vistas deben conservar rollback.');
        denegarEmpresas(fn() => $app->exec('UPDATE v_emp_empresas SET inicio=1 WHERE idEmpresa=101'), [1644]);
        $login = 'require ' . var_export($root . '/login.php', true) . ';';
        foreach (['deshabilitada', 'vencida', 'global'] as $reason) {
            if ($reason === 'vencida') {
                $admin->exec('UPDATE empresas_modulos SET habilitado=1, licenciaExpira=UTC_TIMESTAMP()-INTERVAL 1 SECOND');
            } elseif ($reason === 'global') {
                $admin->exec('UPDATE modulos SET habilitado=0');
            }
            [$body, $meta] = ejecutarEmpresas($login, [
                'csrf' => 'prueba', 'usuario' => 'anfitrion@example.test',
                'password' => 'ClavePrueba123!', 'recordar' => '1',
            ], ['csrf' => 'prueba']);
            comprobarEmpresas((int) $meta['usuario_id'] === $id,
                "Una licencia $reason no debe impedir el inicio de sesion.");
        }
        [$body, $meta] = ejecutarEmpresas($login, [
            'csrf' => 'prueba', 'usuario' => 'anfitrion@example.test', 'password' => 'Incorrecta',
        ], ['csrf' => 'prueba']);
        comprobarEmpresas($meta['usuario_id'] === null
            && (int) $app->query("SELECT intentos FROM v_emp_intentos_login WHERE usuario='anfitrion@example.test'")->fetchColumn() === 1,
            'El control de intentos debe conservar su upsert sobre la vista.');
        $admin->exec("UPDATE cuentas SET habilitado=0 WHERE idCuenta=$id");
        [$body, $meta] = ejecutarEmpresas($login, [
            'csrf' => 'prueba', 'usuario' => 'anfitrion@example.test', 'password' => 'ClavePrueba123!',
        ], ['csrf' => 'prueba']);
        comprobarEmpresas($meta['usuario_id'] === null, 'Las cuentas deshabilitadas deben seguir bloqueadas.');
        $admin->exec("UPDATE cuentas SET habilitado=1 WHERE idCuenta=$id");
        $recovery = $app->prepare('INSERT INTO v_emp_recuperacion_password
            (idCuenta,codigoHash,expira) VALUES (?,?,UTC_TIMESTAMP()+INTERVAL 5 MINUTE)
            ON DUPLICATE KEY UPDATE codigoHash=VALUES(codigoHash), expira=VALUES(expira)');
        $recovery->execute([$id, password_hash('0000000000', PASSWORD_DEFAULT)]);
        $recovery->execute([$id, password_hash('1234567890', PASSWORD_DEFAULT)]);
        [$body, $meta] = ejecutarEmpresas('require ' . var_export($root . '/verificar_codigo.php', true) . ';',
            ['csrf' => 'prueba', 'codigo' => '1234567890'],
            ['csrf' => 'prueba', 'rec_correo' => 'anfitrion@example.test']);
        comprobarEmpresas((int) $meta['rec_cuenta'] === $id, 'Debe verificar codigos de recuperacion sin licencia de modulos.');
        [$body, $meta] = ejecutarEmpresas('require ' . var_export($root . '/nueva_password.php', true) . ';',
            ['csrf' => 'prueba', 'password' => 'NuevaClave123!', 'password2' => 'NuevaClave123!'],
            ['csrf' => 'prueba', 'rec_cuenta' => $id, 'rec_correo' => 'anfitrion@example.test']);
        comprobarEmpresas((int) $meta['rec_sesiones_pendientes'] === $id
            && password_verify('NuevaClave123!', $app->query("SELECT pwd FROM v_emp_cuentas WHERE idCuenta=$id")->fetchColumn())
            && (int) $app->query('SELECT COUNT(*) FROM v_emp_recuperacion_password')->fetchColumn() === 0,
            'Debe consumir el codigo y cambiar la contrasena atomicamente mediante vistas.');
        comprobarEmpresas((int) $app->query('SELECT COUNT(*) FROM v_emp_sesiones_persistentes')->fetchColumn() === 3,
            'Las sesiones recordadas deben seguir guardandose con modulos deshabilitados.');
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $persistent = $app->prepare('INSERT INTO v_emp_sesiones_persistentes
            (selector,validadorHash,idCuenta,vence,csrf) VALUES (?,?,?,?,?)');
        $persistent->execute([$selector, hash('sha256', $validator), $id, time() + 60, str_repeat('a', 64)]);
        $restore = 'require_once ' . var_export($root . '/util/Seguridad/verificar.php', true)
            . '; require_once ' . var_export($root . '/util/BaseDatos/db.php', true)
            . '; $_COOKIE[COOKIE_SESION_PERSISTENTE]=' . var_export($selector . ':' . $validator, true)
            . '; echo haySesionActiva(false) ? "RESTAURADA" : "SIN_SESION";';
        [$body, $meta] = ejecutarEmpresas($restore);
        comprobarEmpresas($body === 'RESTAURADA' && (int) $meta['usuario_id'] === $id
            && $app->query("SELECT validadorHash FROM v_emp_sesiones_persistentes WHERE selector='$selector'")
                ->fetchColumn() !== hash('sha256', $validator),
            'Debe restaurar y rotar una sesion mediante vistas, sin depender de licencias.');
        $app->exec("UPDATE v_emp_sesiones_persistentes SET vence=0 WHERE selector='$selector'");
        [$body, $meta] = ejecutarEmpresas($restore);
        comprobarEmpresas($body === 'SIN_SESION' && $meta['usuario_id'] === null
            && (int) $app->query("SELECT COUNT(*) FROM v_emp_sesiones_persistentes WHERE selector='$selector'")
                ->fetchColumn() === 0,
            'Debe rechazar y eliminar una sesion persistente vencida.');
        [$body, $meta] = ejecutarEmpresas('require ' . var_export($root . '/nueva_password.php', true) . ';',
            ['csrf' => 'prueba', 'cerrar_sesiones' => 'si'],
            ['csrf' => 'prueba', 'rec_sesiones_pendientes' => $id]);
        comprobarEmpresas((int) $app->query('SELECT COUNT(*) FROM v_emp_sesiones_persistentes')->fetchColumn() === 0,
            'Debe poder revocar las sesiones tras recuperar la contrasena.');
        [$body, $meta] = ejecutarEmpresas('require_once ' . var_export($root . '/util/BaseDatos/db.php', true)
            . '; require_once ' . var_export($root . '/util/Soporte/contacto.php', true)
            . '; echo obtenerTelefonoSoporte(getPDO()) !== null ? "SOPORTE_OK" : "SIN_SOPORTE";');
        comprobarEmpresas($body === 'SOPORTE_OK', 'El soporte debe estar disponible sin licencia vigente.');
        comprobarEmpresas((int) $admin->query("SELECT COUNT(*) FROM logs_cuentas WHERE idCuenta=$id")->fetchColumn() > 0,
            'Deben mantenerse los triggers de auditoria al escribir mediante vistas.');
    }
    echo "OK: $checks comprobaciones de Empresas, permisos, migraciones y paginas reales.\n";
} finally {
    if (isset($app) && $app->inTransaction()) {
        $app->rollBack();
    }
    if ($userCreated) {
        $admin->exec("DROP USER $account");
    }
    foreach (array_reverse($bases) as $base) {
        $admin->exec("DROP DATABASE `$base`");
    }
}
