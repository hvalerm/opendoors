<?php
// Ejecutar: php tests\startup.php. Usa SQLite y un servidor HTTP temporales, sin BD real.
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/Modulos/OpenDoors/Nucleo/util/estado_dispositivo.php';
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'opendoors_startup_' . bin2hex(random_bytes(6));
mkdir($tmp);
mkdir($tmp . '/Startup');
mkdir($tmp . '/util');
mkdir($tmp . '/sessions');
$directorioSeguimientoAnterior = getenv('OPENDOORS_SEGUIMIENTO_DIR');
putenv('OPENDOORS_SEGUIMIENTO_DIR=' . $tmp . DIRECTORY_SEPARATOR . 'estados');
require_once $root . '/Modulos/OpenDoors/Nucleo/util/estado_temporal.php';
$checks = 0;
$server = null;
$pdo = null;

function comprobarStartup(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}

function cifrarStartup(string $value): string
{
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($value, 'aes-256-cbc',
        hash('sha256', 'clave-exclusiva-startup-test', true), OPENSSL_RAW_DATA, $iv);
    $package = $iv . pack('v', strlen($cipher)) . $cipher;
    return bin2hex($package . random_bytes(500 - strlen($package)));
}

try {
    foreach (['URL_BASE', 'URL_BASE='] as $configuracionInvalida) {
        putenv($configuracionInvalida);
        $errorConfiguracion = null;
        try {
            require $root . '/util/Configuracion/DatosWeb.php';
        } catch (RuntimeException $error) {
            $errorConfiguracion = $error;
        }
        comprobarStartup($errorConfiguracion !== null
            && $errorConfiguracion->getMessage() === 'Falta la variable de entorno URL_BASE.',
            'Debe indicar que falta URL_BASE.');
    }
    foreach (['/instalacion', 'ftp://puertas.example.test', 'https://puertas.example.test/?a=1'] as $urlInvalida) {
        putenv('URL_BASE=' . $urlInvalida);
        $errorConfiguracion = null;
        try {
            require $root . '/util/Configuracion/DatosWeb.php';
        } catch (RuntimeException $error) {
            $errorConfiguracion = $error;
        }
        comprobarStartup($errorConfiguracion !== null
            && str_contains($errorConfiguracion->getMessage(), 'URL_BASE debe ser una URL absoluta'),
            'Debe rechazar una URL base incompatible.');
    }
    foreach ([
        'http://localhost:8080/OpenDoors_V2/' => 'http://localhost:8080/OpenDoors_V2',
        'https://puertas.example.test/instalacion/' => 'https://puertas.example.test/instalacion',
        '//puertas.example.test/instalacion/' => 'https://puertas.example.test/instalacion',
        'puertas.example.test:8443/instalacion/' => 'https://puertas.example.test:8443/instalacion',
    ] as $configurada => $esperada) {
        putenv('URL_BASE=' . $configurada);
        require $root . '/util/Configuracion/DatosWeb.php';
        comprobarStartup($urlBase === $esperada && $urlLogin === $esperada . '/login',
            'La URL base debe conservar HTTP o HTTPS, o agregar HTTPS cuando falte.');
    }
    putenv('URL_BASE=puertas.example.test/instalacion/');
    require $root . '/util/Configuracion/DatosWeb.php';
    comprobarStartup($urlBase === 'https://puertas.example.test/instalacion'
        && $urlLogin === 'https://puertas.example.test/instalacion/login',
        'La URL base sin protocolo debe usar HTTPS, conservar la ruta y eliminar la barra final.');
    foreach (['Startup/startup.php', 'Startup/configuracionInicial.php', 'index.php', 'licencia_expirada.php', 'accesoPuerta.php', 'login.php', 'logout.php', 'nueva_password.php',
        'util/Seguridad/enc.php', 'util/Seguridad/verificar.php', 'util/Seguridad/seguridad.php', 'util/Seguridad/modulos.php', 'util/Seguridad/intentos_login.php',
        'util/Seguridad/sesion_persistente.php',
        'util/Seguridad/estado_modulo.php',
        'util/Interfaz/actualizacionVisual.js',
        'util/Cuentas/recuperar_comun.php',
        'util/Configuracion/DatosWeb.php', 'util/Soporte/contacto.php', 'util/BaseDatos/db.php',
        'ApiSystem/api_board.php', 'ApiSystem/api_microcontrolador.php',
        'ApiSystem/api_restore.php', 'ApiSystem/ordenDeApertura_porLinkAcceso.php',
        'ModoOrquestista/Orquestista.php', 'Modulos/OpenDoors/menuLateral.php', 'Modulos/OpenDoors/guia.php',
        'Modulos/OpenDoors/menuLateral.js', 'Modulos/GESTALO/menuLateral.php',
        'Modulos/GESTALO/Nucleo/util/db.php',
        'Modulos/OpenDoors/Nucleo/accesoPuerta.php', 'Modulos/OpenDoors/Nucleo/puertaAccionada.php',
        'Modulos/OpenDoors/Nucleo/util/api_dispositivo.php',
        'Modulos/OpenDoors/Nucleo/ApiSystem/api_board.php', 'Modulos/OpenDoors/Nucleo/ApiSystem/api_microcontrolador.php',
        'Modulos/OpenDoors/Nucleo/ApiSystem/api_restore.php', 'Modulos/OpenDoors/Nucleo/ApiSystem/ordenDeApertura_porLinkAcceso.php',
        'Modulos/OpenDoors/Nucleo/util/aperturas.php', 'Modulos/OpenDoors/Nucleo/util/vigencia_accesos.php',
        'Modulos/OpenDoors/Nucleo/util/listado_accesos.php',
        'Modulos/OpenDoors/Nucleo/util/estado_dispositivo.php',
        'Modulos/OpenDoors/Nucleo/util/estado_temporal.php',
        'Modulos/OpenDoors/Nucleo/util/monitor_apertura.php',
        'Modulos/OpenDoors/Nucleo/util/iniciar_seguimiento.php',
        'Modulos/OpenDoors/Configuracion/comunLocales.php',
        'Modulos/OpenDoors/Configuracion/locales.php', 'Modulos/OpenDoors/Configuracion/locales.css',
        'Modulos/OpenDoors/Configuracion/configuracionLocal.php',
        'Modulos/OpenDoors/Configuracion/RestaurarInformacion.php',
        'Modulos/OpenDoors/Nucleo/Microcontroladores/verEstado.php',
        'Modulos/OpenDoors/Nucleo/Microcontroladores/verActividad.php',
        'Modulos/OpenDoors/Nucleo/Dashboard/resumen.php',
        'Modulos/OpenDoors/Nucleo/Locales/localSeleccionado.php',
        'Modulos/OpenDoors/Nucleo/Accesos/SeleccionarLocalAcceso.php',
        'Modulos/OpenDoors/Nucleo/Accesos/localSeleccionado.php',
        'Modulos/OpenDoors/Nucleo/Accesos/CrearAccesoLocal.php',
        'Modulos/OpenDoors/Nucleo/Accesos/vetanaDelAcceso.php',
        'Modulos/OpenDoors/Nucleo/Accesos/listarAccesos.php',
        'Modulos/OpenDoors/Nucleo/Accesos/busquedaAccesoRevocar.php',
        'Modulos/OpenDoors/Nucleo/Accesos/revocarAcceso.php'] as $file) {
        if (!is_dir(dirname($tmp . '/' . $file))) {
            mkdir(dirname($tmp . '/' . $file), 0777, true);
        }
        copy($root . '/' . $file, $tmp . '/' . $file);
    }
    $startupInicial = $tmp . '/Startup/configuracionInicial.php';
    file_put_contents($startupInicial, str_replace(' FOR UPDATE', '', file_get_contents($startupInicial)));
    $loginPrueba = $tmp . '/login.php';
    file_put_contents($loginPrueba, str_replace(' FOR UPDATE', '', file_get_contents($loginPrueba)));
    $nuevaPassword = $tmp . '/nueva_password.php';
    file_put_contents($nuevaPassword, str_replace('NOW()', 'CURRENT_TIMESTAMP', file_get_contents($nuevaPassword)));
    file_put_contents($tmp . '/util/Configuracion/DatosWeb.php', str_replace(
        [var_export($nombreWeb, true), var_export($rutaApi, true), var_export($rutaAccesoPuerta, true)],
        ["'Puertas & <Prueba>'", "'servicios'", "'entrada'"],
        file_get_contents($tmp . '/util/Configuracion/DatosWeb.php')
    ));
    $vistaDispositivos = $tmp . '/Modulos/OpenDoors/Nucleo/Microcontroladores/verEstado.php';
    file_put_contents($vistaDispositivos, str_replace(
        'TIMESTAMPDIFF(SECOND, m.ultimaConsulta, UTC_TIMESTAMP())',
        'CAST(strftime("%s", "now") - strftime("%s", m.ultimaConsulta) AS INTEGER)',
        file_get_contents($vistaDispositivos)
    ));
    $vistaDashboard = $tmp . '/Modulos/OpenDoors/Nucleo/Dashboard/resumen.php';
    file_put_contents($vistaDashboard, str_replace(
        'TIMESTAMPDIFF(SECOND, m.ultimaConsulta, UTC_TIMESTAMP())',
        'CAST(strftime("%s", "now") - strftime("%s", m.ultimaConsulta) AS INTEGER)',
        file_get_contents($vistaDashboard)
    ));
    $apiDispositivo = $tmp . '/Modulos/OpenDoors/Nucleo/util/api_dispositivo.php';
    file_put_contents($apiDispositivo, str_replace(
        ['FOR UPDATE', 'UTC_TIMESTAMP()'], ['', 'CURRENT_TIMESTAMP'], file_get_contents($apiDispositivo)
    ));
    $seguimiento = $tmp . '/Modulos/OpenDoors/Nucleo/util/aperturas.php';
    file_put_contents($seguimiento, str_replace(
        ['FOR UPDATE', 'UTC_TIMESTAMP()'], ['', 'CURRENT_TIMESTAMP'], file_get_contents($seguimiento)
    ));
    $estadoDispositivo = $tmp . '/Modulos/OpenDoors/Nucleo/util/estado_dispositivo.php';
    file_put_contents($estadoDispositivo, str_replace(
        ['TIMESTAMPDIFF(SECOND, m.ultimaConsulta, UTC_TIMESTAMP())', ' FOR UPDATE'],
        ['CAST(strftime("%s", "now") - strftime("%s", m.ultimaConsulta) AS INTEGER)', ''],
        file_get_contents($estadoDispositivo)
    ));
    $apiAcceso = $tmp . '/Modulos/OpenDoors/Nucleo/ApiSystem/ordenDeApertura_porLinkAcceso.php';
    file_put_contents($apiAcceso, str_replace(
        [' FOR UPDATE', 'UTC_TIMESTAMP()'], ['', 'CURRENT_TIMESTAMP'], file_get_contents($apiAcceso)
    ));
    $vistaAcceso = $tmp . '/Modulos/OpenDoors/Nucleo/accesoPuerta.php';
    file_put_contents($vistaAcceso, str_replace('UTC_TIMESTAMP()', 'CURRENT_TIMESTAMP', file_get_contents($vistaAcceso)));
    file_put_contents($tmp . '/Modulos/OpenDoors/Nucleo/util/iniciar_seguimiento.php', '<?php
function iniciarSeguimientoApertura(int $idLocal, int $idEmpresa, string $idSolicitud): void {
    if (is_file(__DIR__ . "/fallar-seguimiento")) {
        throw new RuntimeException("Fallo de seguimiento simulado.");
    }
}');
    file_put_contents($tmp . '/util/BaseDatos/db.php', '<?php
require_once __DIR__ . "/../Seguridad/seguridad.php";
function getPDO(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO("sqlite:" . __DIR__ . "/../../test.sqlite", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("PRAGMA foreign_keys = ON");
        $pdo->sqliteCreateCollation("utf8mb4_unicode_ci", "strcasecmp");
        $pdo->sqliteCreateFunction("CONCAT", static fn(...$valores): string => implode("", $valores));
    }
    return $pdo;
}');
    file_put_contents($tmp . '/Modulos/OpenDoors/Nucleo/util/db.php', '<?php
require_once __DIR__ . "/../../../../util/BaseDatos/db.php";
function getOpenDoorsPDO(): PDO {
    if (is_file(__DIR__ . "/fallar-conexion-prueba")) {
        throw new PDOException("Conexion de OpenDoors bloqueada para la prueba.");
    }
    return getPDO();
}');
    copy(__DIR__ . '/router.php', $tmp . '/routerRutas.php');
    file_put_contents($tmp . '/router.php', '<?php
putenv("OPENDOORS_ENC_KEY=clave-exclusiva-startup-test");
if (($_SERVER["HTTP_X_STARTUP_TEST_MODE"] ?? "") === "sin-clave") putenv("OPENDOORS_ENC_KEY");
if (($_SERVER["HTTP_X_STARTUP_TEST_MODE"] ?? "") === "https") $_SERVER["HTTPS"] = "on";
return require __DIR__ . "/routerRutas.php";
');
    file_put_contents($tmp . '/sesion.php', '<?php
require __DIR__ . "/util/Seguridad/verificar.php";
iniciarSesionSegura();
header("Content-Type: application/json");
echo json_encode($_SESSION);
');
    file_put_contents($tmp . '/protegida.php', '<?php
require __DIR__ . "/util/Seguridad/verificar.php";
requerirSesion();
');
    file_put_contents($tmp . '/preparar_recuperacion.php', '<?php
require __DIR__ . "/util/Seguridad/verificar.php";
iniciarSesionSegura();
$_SESSION["rec_cuenta"] = (int) $_GET["cuenta"];
$_SESSION["rec_correo"] = "anfitrion@example.test";
');
    file_put_contents($tmp . '/simular_inactividad.php', '<?php
require __DIR__ . "/util/Seguridad/verificar.php";
iniciarSesionSegura();
$_SESSION["ultima_actividad"] = time() - 1801;
');
    file_put_contents($tmp . '/simular_licencia_anterior.php', '<?php
require __DIR__ . "/util/Seguridad/verificar.php";
iniciarSesionSegura();
$_SESSION["licencia_expirada"] = ["empresa" => "Empresa", "fecha" => "2000-01-01"];
');
    file_put_contents($tmp . '/simular_sesion_anterior.php', '<?php
require __DIR__ . "/util/Seguridad/verificar.php";
iniciarSesionSegura();
unset($_SESSION["version_sesion"]);
');
    file_put_contents($tmp . '/recuperacion.php', '<?php
require __DIR__ . "/util/Cuentas/recuperar_comun.php";
recInicio("Recuperar", "Prueba");
recFin();
');
    $pdo = new PDO('sqlite:' . $tmp . '/test.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE empresas (idEmpresa INTEGER PRIMARY KEY, nombreEmpresa TEXT,
        duenoEmpresa TEXT, telefonoContacto TEXT, inicio INTEGER, habilitado INTEGER DEFAULT 1)');
    $pdo->exec("INSERT INTO empresas (idEmpresa, nombreEmpresa, duenoEmpresa, telefonoContacto, inicio) VALUES
        (1, '<Empresa & nueva>', '<Dueno & cliente>', '+51000000000', 1),
        (2, 'Configurada', 'Dueno', '+51000000000', 0),
        (3, 'Automatica', 'Dueno', '+51000000000', 1),
        (4, 'Fallo', 'Dueno', '+51000000000', 1),
        (5, 'Empresa cinco', 'Dueno', '+51000000000', 1),
        (6, 'Deshabilitada', 'Dueno', '+51000000000', 1)");
    $pdo->exec('UPDATE empresas SET habilitado = 0 WHERE idEmpresa = 6');
    $pdo->exec('CREATE TABLE cuentas (idCuenta INTEGER PRIMARY KEY AUTOINCREMENT, nombreCuenta TEXT,
        correoCuenta TEXT, pwd TEXT, habilitado INTEGER DEFAULT 1, versionSesion INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE sesiones_persistentes (selector TEXT PRIMARY KEY, validadorHash TEXT NOT NULL,
        anteriorHash TEXT, anteriorHasta INTEGER, idCuenta INTEGER NOT NULL, vence INTEGER NOT NULL, csrf TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE recuperacion_password (idCuenta INTEGER PRIMARY KEY, verificado INTEGER, expira TEXT)');
    $pdo->exec('CREATE TABLE cargos (idCargo INTEGER PRIMARY KEY)');
    $pdo->exec('INSERT INTO cargos VALUES (1)');
    $pdo->exec('CREATE TABLE intentos_login (usuario TEXT PRIMARY KEY, intentos INTEGER NOT NULL DEFAULT 0, bloqueadoHasta TEXT)');
    $pdo->exec('CREATE TABLE empresas_cuentas (idEmpresa INTEGER REFERENCES empresas(idEmpresa),
        idCuenta INTEGER REFERENCES cuentas(idCuenta), idCargo INTEGER REFERENCES cargos(idCargo),
        habilitado INTEGER NOT NULL DEFAULT 1,
        PRIMARY KEY (idEmpresa, idCuenta))');
    $pdo->exec('CREATE TABLE modulos (idModulo INTEGER PRIMARY KEY, nombreModulo TEXT NOT NULL, habilitado INTEGER NOT NULL DEFAULT 1)');
    $pdo->exec('CREATE TABLE empresas_modulos (idEmpresa INTEGER REFERENCES empresas(idEmpresa),
        idModulo INTEGER REFERENCES modulos(idModulo), habilitado INTEGER NOT NULL DEFAULT 0,
        licenciaExpira TEXT NOT NULL DEFAULT "2099-12-31 00:00:00",
        PRIMARY KEY (idEmpresa, idModulo))');
    $pdo->exec("INSERT INTO modulos (idModulo, nombreModulo) VALUES (1, 'OpenDoors'), (2, 'GESTALO'),
        (3, 'Otro & <modulo>')");
    $pdo->exec('INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado) VALUES (1, 1, 1), (1, 2, 1)');
    $pdo->exec('CREATE TABLE locales (idLocal INTEGER PRIMARY KEY, idEmpresa INTEGER,
        nombreLocal TEXT, direccionLocal TEXT, latitud TEXT, longitud TEXT, visible INTEGER DEFAULT 1, habilitado INTEGER DEFAULT 1,
        accionar INTEGER DEFAULT 0, zonaHoraria TEXT NOT NULL DEFAULT "America/Guayaquil",
        aperturaId TEXT, aperturaEstado TEXT, aperturaVenceEn TEXT,
        aperturaIdAcceso INTEGER UNIQUE REFERENCES accesos(idAcceso))');
    $pdo->exec('CREATE TABLE soporte (idSoporte INTEGER PRIMARY KEY, telefonoContacto TEXT)');
    $pdo->exec('CREATE TABLE microcontroladores (idMicrocontrolador INTEGER PRIMARY KEY, idLocal INTEGER,
        idEmpresa INTEGER, ultimaConsulta TEXT, ultimaApertura TEXT, habilitado INTEGER,
        cantidadAperturasExitosas INTEGER NOT NULL DEFAULT 0, cantidadAperturasFallidas INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE accesos (idAcceso INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT UNIQUE, idLocal INTEGER, idEmpresa INTEGER,
        activoDesde TEXT, activoHasta TEXT, ejecutado INTEGER DEFAULT 0, habilitado INTEGER DEFAULT 1,
        eliminado INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal)
        VALUES (999, 1, 'Local por defecto', 'Direccion')");
    comprobarStartup((int) $pdo->query('SELECT visible FROM locales WHERE idLocal = 999')->fetchColumn() === 1,
        'Un local nuevo debe ser visible por defecto.');
    $pdo->exec('DELETE FROM locales WHERE idLocal = 999');
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (1, 1, 'Local de prueba', 'Direccion de prueba', 1)");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('TokenPrueba', 1, 1, '2000-01-01 00:00:00', '2099-12-31 23:59:59')");

    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException($errstr);
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'session.use_strict_mode=1',
        '-d', 'session.save_path=' . $tmp . '/sessions', '-S', $address, '-t', $tmp, $tmp . '/router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $tmp . '/php.log', 'a'],
            2 => ['file', $tmp . '/php.log', 'a']], $pipes, $tmp);
    if (!is_resource($server)) {
        throw new RuntimeException('No se pudo iniciar PHP de pruebas.');
    }
    fclose($pipes[0]);
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
        if ($probe !== false) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    comprobarStartup($ready, 'El servidor de pruebas no responde.');
    $cookies = [];
    $request = function (array $get, string $entry = 'Startup/startup', string $mode = '',
        ?array $post = null, array $additionalHeaders = []) use ($address, &$cookies): array {
        $headers = ['User-Agent: OpenDoorsStartupTest', 'X-Startup-Test-Mode: ' . $mode];
        if ($cookies) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(
                fn($key, $value) => "$key=$value", array_keys($cookies), $cookies));
        }
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        if ($additionalHeaders) {
            array_push($headers, ...$additionalHeaders);
        }
        $context = stream_context_create(['http' => [
            'method' => $post === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $post === null ? '' : http_build_query($post),
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10,
        ]]);
        $body = file_get_contents('http://' . $address . '/' . $entry . '?' . http_build_query($get), false, $context);
        if ($body === false) {
            throw new RuntimeException('Fallo HTTP de pruebas.');
        }
        $status = 0;
        $location = '';
        foreach ($http_response_header as $header) {
            if (preg_match('/^HTTP\/\S+ (\d+)/', $header, $m)) $status = (int) $m[1];
            if (preg_match('/^Location:\s*(.*)/i', $header, $m)) $location = $m[1];
            if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $header, $m)) $cookies[$m[1]] = $m[2];
        }
        comprobarStartup(!preg_match('/(Warning:|Fatal error:|SQLSTATE|Undefined array key)/', $body),
            'Error PHP/SQL en la respuesta.');
        return ['status' => $status, 'location' => $location, 'body' => $body, 'headers' => $http_response_header];
    };
    $csrf = function (array $response): string {
        if (!preg_match('/name="csrf" value="([^"]+)"/', $response['body'], $m)) {
            throw new RuntimeException('No se encontro el CSRF.');
        }
        return $m[1];
    };
    $get = ['id' => cifrarStartup('1')];
    $post = [
        'nombreEmpresa' => 'Empresa actualizada', 'paisTelefono' => 'PE', 'telefonoContacto' => '999 888 777',
        'nombreCuenta' => 'Nombre manipulado', 'correoCuenta' => 'anfitrion@example.test',
        'pwd' => 'ClaveSegura123!', 'pwdConfirmacion' => 'ClaveSegura123!', 'ingreso' => 'manual',
    ];
    $response = $request([], 'protegida.php');
    comprobarStartup($response['status'] === 302
        && $response['location'] === 'https://puertas.example.test/instalacion/',
        'Una sesion no activa debe redirigir a la URL base configurada.');
    comprobarStartup($request([], 'index.php')['location'] === 'login',
        'La pagina inicial debe dirigir al inicio de sesion.');
    comprobarStartup(str_contains($request([], 'login')['body'], 'Tu sesión expiró. Inicia sesión nuevamente.')
        && !str_contains($request([], 'login')['body'], 'Tu sesión expiró. Inicia sesión nuevamente.'),
        'El aviso de sesion expirada debe mostrarse una sola vez.');
    $request([], 'simular_licencia_anterior.php');
    $licenciaAnterior = $request([], 'licencia_expirada.php');
    comprobarStartup($licenciaAnterior['status'] === 302 && $licenciaAnterior['location'] === 'login',
        'Una licencia de empresa guardada en una sesion anterior no debe bloquear el ingreso.');
    $sinDispositivo = $request([], 'accesoPuerta.php', '', ['accion' => 'validar', 'token' => 'TokenPrueba']);
    comprobarStartup((json_decode($sinDispositivo['body'], true)['valido'] ?? true) === false
        && $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba'])['status'] === 409
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0,
        'Sin dispositivo no debe emitirse la orden ni consumirse el acceso.');
    $pdo->exec("INSERT INTO microcontroladores (idMicrocontrolador, idLocal, idEmpresa, ultimaConsulta, habilitado)
        VALUES (10, 1, 1, datetime('now'), 1)");
    foreach ([
        ["datetime('now', '-16 seconds')", 1, 'inactivo'],
        ["datetime('now')", 0, 'deshabilitado'],
    ] as [$fecha, $habilitado, $motivo]) {
        $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = $fecha, habilitado = $habilitado WHERE idMicrocontrolador = 10");
        $vista = $request(['token' => 'TokenPrueba'], 'accesoPuerta');
        $estado = $request([], 'accesoPuerta.php', '', ['accion' => 'validar', 'token' => 'TokenPrueba']);
        $ordenBloqueada = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba']);
        comprobarStartup(str_contains($vista['body'], 'dispositivo de apertura está ' . $motivo)
            && preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $vista['body']) === 1
            && (json_decode($estado['body'], true)['valido'] ?? true) === false
            && $ordenBloqueada['status'] === 409
            && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0,
            "El dispositivo $motivo no debe habilitar ni consumir el acceso.");
    }
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now'), habilitado = 1 WHERE idMicrocontrolador = 10");
    $marcaFallo = $tmp . '/Modulos/OpenDoors/Nucleo/util/fallar-seguimiento';
    touch($marcaFallo);
    $falloSeguimiento = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba']);
    comprobarStartup($falloSeguimiento['status'] === 500
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0
        && (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 1')->fetchColumn() === 0,
        'Un fallo al iniciar el seguimiento debe revertir la orden y conservar el acceso.');
    unlink($marcaFallo);
    $response = $request(['token' => 'TokenPrueba'], 'accesoPuerta');
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '<title>Acceso | Puertas &amp; &lt;Prueba&gt;</title>')
        && str_contains($response['body'], 'action="/instalacion/servicios/ordenDeApertura_porLinkAcceso"')
        && str_contains($response['body'], 'fetch(window.location.href,')
        && str_contains($response['body'], 'setInterval(consultar, 1500)'),
        'El acceso publico no aplica el nombre o las rutas configuradas en el mismo sitio.');
    $response = $request([], 'accesoPuerta.php', '', ['accion' => 'validar', 'token' => 'TokenPrueba']);
    comprobarStartup(json_decode($response['body'], true) === ['valido' => true, 'mensaje' => ''],
        'La validacion no reconoce un acceso vigente.');
    $pdo->exec("UPDATE accesos SET ejecutado = 1 WHERE token = 'TokenPrueba'");
    $response = $request([], 'accesoPuerta.php', '', ['accion' => 'validar', 'token' => 'TokenPrueba']);
    comprobarStartup(json_decode($response['body'], true) === ['valido' => false, 'mensaje' => 'Acceso usado.'],
        'La validacion no detecta un acceso ya usado.');
    $pdo->exec("UPDATE accesos SET ejecutado = 0 WHERE token = 'TokenPrueba'");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('TokenSegundo', 1, 1, '2000-01-01 00:00:00', '2099-12-31 23:59:59')");
    $response = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', '',
        ['token' => 'TokenPrueba', 'confirmar' => '1']);
    comprobarStartup($response['status'] === 303 && str_contains($response['location'], 'confirmacion='),
        'No genera la confirmacion de apertura para el huesped.');
    $confirmacion = [];
    parse_str((string) parse_url($response['location'], PHP_URL_QUERY), $confirmacion);
    comprobarStartup((int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0
        && (int) $pdo->query('SELECT aperturaIdAcceso FROM locales WHERE idLocal = 1')->fetchColumn() > 0,
        'Una orden pendiente debe reservar el acceso sin consumirlo.');
    $validacionPendiente = json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenPrueba',
    ])['body'], true);
    $mensajeEspera = 'Hay una apertura en curso. Por favor, espera unos segundos; normalmente tarda menos de un minuto.';
    comprobarStartup($validacionPendiente === ['valido' => false, 'mensaje' => $mensajeEspera]
        && $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba'])['status'] === 409,
        'No debe permitirse otra orden del mismo acceso mientras esta pendiente.');
    $vistaSegundo = $request(['token' => 'TokenSegundo'], 'accesoPuerta');
    $estadoSegundo = json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true);
    comprobarStartup($vistaSegundo['status'] === 200 && str_contains($vistaSegundo['body'], $mensajeEspera)
        && preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $vistaSegundo['body']) === 1
        && $estadoSegundo === ['valido' => false, 'mensaje' => $mensajeEspera]
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenSegundo'")->fetchColumn() === 0,
        'Otra persona debe esperar mientras el mismo local tenga una apertura pendiente.');
    $respuestaSimultanea = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: [
        'token' => 'TokenSegundo', 'confirmar' => '1',
    ]);
    comprobarStartup($respuestaSimultanea['status'] === 303
        && $respuestaSimultanea['location'] === '/instalacion/entrada?token=TokenSegundo'
        && $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenSegundo'])['status'] === 409,
        'Un clic simultaneo debe devolver al huesped al enlace y conservar el rechazo de la API.');
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (9, 1, 'Otro local', 'Direccion', 1)");
    $pdo->exec("INSERT INTO microcontroladores (idMicrocontrolador, idLocal, idEmpresa, ultimaConsulta, habilitado)
        VALUES (12, 9, 1, datetime('now'), 1)");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('TokenOtroLocal', 9, 1, '2000-01-01 00:00:00', '2099-12-31 23:59:59')");
    comprobarStartup(json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenOtroLocal',
    ])['body'], true) === ['valido' => true, 'mensaje' => ''],
        'La apertura pendiente de otro local no debe bloquear el acceso.');
    $pdo->exec("UPDATE accesos SET idLocal = 9 WHERE token = 'TokenPrueba'");
    comprobarStartup($request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba'])['status'] === 409,
        'Cambiar el local no debe permitir una segunda orden del mismo acceso.');
    $pdo->exec("UPDATE accesos SET idLocal = 1 WHERE token = 'TokenPrueba'");
    $pdo->exec("DELETE FROM accesos WHERE token = 'TokenOtroLocal'");
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador = 12');
    $pdo->exec('DELETE FROM locales WHERE idLocal = 9');
    comprobarStartup(str_starts_with($response['location'], '../ModoOrquestista/OpenDoors/puertaAccionada?'),
        'La confirmacion se redirige a una ruta con extension.');
    $response = $request($confirmacion, 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], 'id="cerrarVentana" hidden')
        && str_contains($response['body'], 'id="avisoCierre" role="status" hidden'),
        'La confirmacion del huesped no ofrece el cierre inicialmente oculto.');
    $idSolicitudTemporal = $pdo->query('SELECT aperturaId FROM locales WHERE idLocal = 1')->fetchColumn();
    publicarEstadoTemporal(1, 1, $idSolicitudTemporal, 'exitosa', 0, 0);
    $marcaConexion = $tmp . '/Modulos/OpenDoors/Nucleo/util/fallar-conexion-prueba';
    touch($marcaConexion);
    $estadoCompartido = $request($confirmacion + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup($estadoCompartido['status'] === 200
        && (json_decode($estadoCompartido['body'], true)['estado'] ?? '') === 'exitosa'
        && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 1')->fetchColumn() === 'pendiente',
        'La confirmacion no lee el estado temporal sin conectar a OpenDoors.');
    unlink($marcaConexion);
    comprobarStartup($request(['confirmacion' => 'invalida', 'estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada')['status'] === 401,
        'Una confirmacion invalida puede consultar el estado temporal.');
    publicarEstadoTemporal(1, 1, $idSolicitudTemporal, 'pendiente', 1, 20);
    $estadoCompartido = json_decode($request($confirmacion + ['estado' => '1'],
        'ModoOrquestista/OpenDoors/puertaAccionada')['body'], true);
    comprobarStartup($estadoCompartido['estado'] === 'pendiente'
        && $estadoCompartido['segundos_restantes'] > 0 && $estadoCompartido['segundos_restantes'] <= 20,
        'La confirmacion no recupera el tiempo restante del estado temporal.');
    $rutaTemporal = rutaEstadoTemporal($idSolicitudTemporal, false);
    $datosTemporales = json_decode(file_get_contents($rutaTemporal), true, 512, JSON_THROW_ON_ERROR);
    $datosTemporales['actualizado'] = microtime(true) - 10;
    file_put_contents($rutaTemporal, json_encode($datosTemporales, JSON_THROW_ON_ERROR));
    $estadoAnterior = $request($confirmacion + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($estadoAnterior['body'], true)['estado'] ?? '') === 'pendiente',
        'Un estado temporal desactualizado debe consultarse en la base.');
    invalidarEstadoTemporal($idSolicitudTemporal);
    $idAntiguo = str_repeat('b', 64);
    publicarEstadoTemporal(1, 1, $idAntiguo, 'fallida', 0, 0);
    $rutaAntigua = rutaEstadoTemporal($idAntiguo, false);
    touch($rutaAntigua, time() - 301);
    clearstatcache(true, $rutaAntigua);
    limpiarEstadosTemporales();
    comprobarStartup(!is_file($rutaAntigua), 'No se limpio el estado temporal antiguo.');
    $response = $request($confirmacion + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'pendiente'
        && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 1')->fetchColumn() === 'pendiente',
        'Consultar una solicitud pendiente no debe modificarla.');
    $response = $request(['confirmacion' => 'invalida'], 'ModoOrquestista/OpenDoors/puertaAccionada.php');
    comprobarStartup(!str_contains($response['body'], 'id="cerrarVentana"'),
        'Una confirmacion invalida muestra el boton de cierre.');
    $credencial = ['cifrado' => cifrarStartup('10')];
    $consulta = 'ApiSystem/api_microcontrolador';
    $restore = 'ApiSystem/api_restore';
    $orden = fn() => (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 1')->fetchColumn();
    $ultimaConsulta = fn() => $pdo->query('SELECT ultimaConsulta FROM microcontroladores WHERE idMicrocontrolador = 10')->fetchColumn();
    $response = $request($credencial, $consulta);
    comprobarStartup($response['status'] === 200 && json_decode($response['body'], true) === ['ok' => true, 'accionar' => 1]
        && $orden() === 1
        && abs(time() - strtotime($ultimaConsulta() . ' UTC')) <= 5,
        'La consulta consume la orden o no guarda la ultima consulta en UTC.');
    $response = $request($credencial, $consulta);
    comprobarStartup(json_decode($response['body'], true) === ['ok' => true, 'accionar' => 1],
        'Una segunda consulta debe seguir mostrando la orden pendiente.');
    $pdo->exec("UPDATE microcontroladores SET habilitado = 0, ultimaConsulta = '2020-01-01 00:00:00' WHERE idMicrocontrolador = 10");
    comprobarStartup($request([], $restore, post: $credencial)['status'] === 403 && $orden() === 1,
        'Un dispositivo deshabilitado pudo restablecer la orden.');
    $pdo->exec('UPDATE microcontroladores SET habilitado = 1 WHERE idMicrocontrolador = 10');
    comprobarStartup($request($credencial, $restore)['status'] === 405 && $orden() === 1,
        'El restablecimiento no debe aceptar GET.');
    $response = $request([], $restore, post: $credencial);
    comprobarStartup($response['status'] === 200 && json_decode($response['body'], true) === ['ok' => true, 'accionar' => 0]
        && $orden() === 0 && $ultimaConsulta() === '2020-01-01 00:00:00'
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 1
        && $pdo->query('SELECT aperturaIdAcceso FROM locales WHERE idLocal = 1')->fetchColumn() === null,
        'Restablecer no limpia la orden o modifica la ultima consulta.');
    comprobarStartup((json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true)['valido'] ?? true) === false,
        'La finalizacion no debe habilitar el acceso si el dispositivo esta inactivo.');
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now') WHERE idMicrocontrolador = 10");
    comprobarStartup(json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true) === ['valido' => true, 'mensaje' => ''],
        'El segundo acceso debe habilitarse al confirmarse la primera apertura.');
    comprobarStartup($request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba'])['status'] === 404,
        'Un acceso confirmado no debe poder utilizarse nuevamente.');
    comprobarStartup((int) $pdo->query('SELECT cantidadAperturasExitosas FROM microcontroladores WHERE idMicrocontrolador = 10')->fetchColumn() === 1,
        'La confirmacion no incrementa aperturas exitosas sin trigger.');
    $response = $request($confirmacion, 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup(str_contains($response['body'], '"estado":"exitosa"')
        && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 1')->fetchColumn() === 'exitosa',
        'La pantalla inicial no entrega la solicitud exitosa.');
    $response = $request($confirmacion + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'exitosa',
        'El resultado debe seguir disponible hasta la siguiente apertura.');
    $request([], $restore, post: $credencial);
    comprobarStartup((int) $pdo->query('SELECT cantidadAperturasExitosas FROM microcontroladores WHERE idMicrocontrolador = 10')->fetchColumn() === 1,
        'El reintento de confirmacion duplica el contador.');
    $pdo->exec("UPDATE accesos SET ejecutado = 0 WHERE token = 'TokenPrueba'");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now') WHERE idMicrocontrolador = 10");
    $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba']);
    $response = $request($credencial, 'ApiSystem/api_board.php');
    comprobarStartup(json_decode($response['body'], true) === ['ok' => true, 'accionar' => 1] && $orden() === 0
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 1,
        'La API anterior ya no consume la orden al consultarla.');

    $pdo->exec('INSERT INTO microcontroladores (idMicrocontrolador, idLocal, idEmpresa, habilitado)
        VALUES (11, 1, 1, 0)');
    $pdo->exec("UPDATE accesos SET ejecutado = 0 WHERE token = 'TokenPrueba'");
    comprobarStartup($request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba'])['status'] === 409
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0,
        'Los dispositivos duplicados no deben consumir el acceso.');
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador = 11');
    $response = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: [
        'token' => 'TokenPrueba', 'confirmar' => '1',
    ]);
    $permisoFallido = [];
    parse_str((string) parse_url($response['location'], PHP_URL_QUERY), $permisoFallido);
    $exitosAntesFallo = $pdo->query('SELECT cantidadAperturasExitosas, ultimaApertura FROM microcontroladores
        WHERE idMicrocontrolador IN (10, 11) ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("UPDATE locales SET aperturaVenceEn = datetime('now', '-1 second') WHERE idLocal = 1");
    comprobarStartup($orden() === 1 && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 1')->fetchColumn() === 'pendiente',
        'Sin peticiones el vencimiento no debe procesarse automaticamente.');
    $response = $request($permisoFallido + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'fallida',
        'La pantalla no procesa el vencimiento al consultar.');
    $request($permisoFallido + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup($orden() === 0
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0
        && $pdo->query('SELECT aperturaIdAcceso FROM locales WHERE idLocal = 1')->fetchColumn() === null
        && array_map('intval', $pdo->query('SELECT cantidadAperturasFallidas FROM microcontroladores
            WHERE idMicrocontrolador IN (10, 11) ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_COLUMN)) === [1]
        && $pdo->query('SELECT cantidadAperturasExitosas, ultimaApertura FROM microcontroladores
            WHERE idMicrocontrolador IN (10, 11) ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC) === $exitosAntesFallo,
        'El fallo no limpia la orden, se duplica o modifica exitos/ultima apertura.');
    $response = $request($permisoFallido + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'fallida',
        'La pantalla confunde el restablecimiento por fallo con un exito.');
    $response = $request($permisoFallido + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'fallida',
        'El resultado fallido debe seguir disponible hasta la siguiente apertura.');
    $request([], $restore, post: $credencial);
    comprobarStartup($pdo->query('SELECT cantidadAperturasExitosas, ultimaApertura FROM microcontroladores
        WHERE idMicrocontrolador IN (10, 11) ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC) === $exitosAntesFallo,
        'Una confirmacion tardia contabiliza un fallo tambien como exito.');
    $vistaFallida = $request($permisoFallido, 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup(str_contains($vistaFallida['body'], 'id="reintentar"')
        && str_contains($vistaFallida['body'], '/instalacion/entrada?token=TokenPrueba'),
        'La confirmacion fallida no ofrece volver al enlace.');
    $response = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'TokenPrueba']);
    comprobarStartup($response['status'] === 200, 'No se puede reintentar un acceso despues de un fallo.');
    $response = $request($permisoFallido + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'sin_solicitud'
        && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 1')->fetchColumn() === 'pendiente',
        'La consulta de un resultado anterior afecta la nueva apertura.');
    $pdo->exec("UPDATE locales SET aperturaVenceEn = datetime('now', '-1 second') WHERE idLocal = 1");
    $validacionTrasFallo = json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true);
    comprobarStartup($validacionTrasFallo === ['valido' => true, 'mensaje' => '']
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 0,
        'El segundo enlace debe resolver un fallo y habilitarse sin el proceso temporal.');
    $response = $request($credencial, $consulta);
    comprobarStartup(json_decode($response['body'], true) === ['ok' => true, 'accionar' => 0]
        && (int) $pdo->query('SELECT cantidadAperturasFallidas FROM microcontroladores WHERE idMicrocontrolador = 10')->fetchColumn() === 2,
        'El dispositivo recibe una orden vencida o no registra el fallo.');
    $pdo->exec("UPDATE locales SET aperturaId = '" . str_repeat('c', 64) . "', aperturaEstado = 'pendiente',
        aperturaVenceEn = datetime('now', '+30 seconds'), aperturaIdAcceso = NULL, accionar = 1 WHERE idLocal = 1");
    comprobarStartup(json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true) === ['valido' => false, 'mensaje' => $mensajeEspera],
        'Una orden manual pendiente tambien debe bloquear el acceso.');
    $pdo->exec("UPDATE locales SET aperturaVenceEn = datetime('now', '-1 second') WHERE idLocal = 1");
    comprobarStartup(json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true) === ['valido' => true, 'mensaje' => '']
        && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 1')->fetchColumn() === 'fallida',
        'El segundo huesped debe recuperar una orden manual vencida si se interrumpio el seguimiento.');
    $pdo->exec("UPDATE locales SET aperturaEstado = 'pendiente', aperturaVenceEn = datetime('now', '+30 seconds'),
        accionar = 1 WHERE idLocal = 1");
    $pdo->exec("UPDATE locales SET aperturaEstado = 'cancelada', accionar = 0 WHERE idLocal = 1");
    comprobarStartup(json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true) === ['valido' => true, 'mensaje' => ''],
        'La cancelacion debe liberar el acceso del segundo huesped.');
    $idPrimerAcceso = (int) $pdo->query("SELECT idAcceso FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn();
    $pdo->exec("UPDATE locales SET aperturaEstado = 'pendiente', aperturaVenceEn = datetime('now', '+30 seconds'),
        aperturaIdAcceso = $idPrimerAcceso, accionar = 0 WHERE idLocal = 1");
    comprobarStartup(json_decode($request([], 'accesoPuerta.php', '', [
        'accion' => 'validar', 'token' => 'TokenSegundo',
    ])['body'], true) === ['valido' => true, 'mensaje' => '']
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn() === 1
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'TokenSegundo'")->fetchColumn() === 0,
        'La consulta del segundo huesped debe resolver el exito sin consumir su propio acceso.');
    unset($orden, $ultimaConsulta);
    $pdo->exec("DELETE FROM accesos WHERE token = 'TokenSegundo'");
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador IN (10, 11)');
    $pdo->exec("UPDATE accesos SET ejecutado = 0 WHERE token = 'TokenPrueba'");
    $pdo->exec('UPDATE locales SET accionar = 0 WHERE idLocal = 1');
    $response = $request([], 'recuperacion.php');
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '<title>Recuperar | Puertas &amp; &lt;Prueba&gt;</title>'),
        'La pantalla comun de recuperacion no usa el nombre configurado.');
    foreach ([
        [], ['id' => ['1']], ['id' => '1'], ['id' => str_repeat('g', 1000)],
        ['id' => str_repeat('0', 1000)], ['id' => cifrarStartup('abc')],
        ['id' => cifrarStartup('0')], ['id' => cifrarStartup('2147483648')],
        ['id' => cifrarStartup('1abc')], ['id' => cifrarStartup('2')], ['id' => cifrarStartup('999')],
    ] as $invalid) {
        $response = $request($invalid);
        comprobarStartup($response['status'] === 404 && $response['body'] === 'Solicitud no encontrada',
            'No rechaza una solicitud invalida o una empresa sin inicio pendiente.');
    }
    $response = $request($get);
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '&lt;Dueno &amp; cliente&gt;')
        && str_contains($response['body'], 'name="nombreCuenta" value="&lt;Dueno &amp; cliente&gt;" readonly')
        && str_contains($response['body'], 'bienvenida a Puertas &amp; &lt;Prueba&gt;.')
        && str_contains($response['body'], 'value="manual" checked'),
        'No muestra la bienvenida, el dueno escapado o la eleccion de ingreso.');
    comprobarStartup(str_contains($response['body'], 'name="nombreEmpresa" value=""')
        && str_contains($response['body'], 'name="telefonoContacto" value=""')
        && str_contains($response['body'], 'name="paisTelefono"')
        && str_contains($response['body'], 'Perú (+51)')
        && str_contains($response['body'], 'value="otro"')
        && !str_contains($response['body'], '&lt;Empresa &amp; nueva&gt;')
        && !str_contains($response['body'], '+51000000000'),
        'El formulario inicial no debe cargar el nombre ni el telefono registrados.');
    comprobarStartup(preg_match('~<input type="password" id="pwdConfirmacion" name="pwdConfirmacion"[^>]* required>~', $response['body']) === 1,
        'El formulario debe solicitar la confirmacion de la contrasena.');
    preg_match_all('~<option value="([A-Z]{2})"[^>]*>([^<]+)</option>~', $response['body'], $paises);
    comprobarStartup(count($paises[1]) >= 245 && count(array_unique($paises[1])) === count($paises[1])
        && str_contains($response['body'], 'Francia (+33)')
        && str_contains($response['body'], 'Japón (+81)')
        && str_contains($response['body'], 'Nigeria (+234)')
        && str_contains($response['body'], 'Nueva Zelanda (+64)')
        && str_contains($response['body'], 'Niue (+683)')
        && str_contains($response['body'], 'República Dominicana (+1)')
        && str_contains($response['body'], 'Canadá (+1)'),
        'El selector debe incluir paises y territorios de todo el mundo, incluso prefijos compartidos.');
    foreach (['   ', str_repeat('a', 101)] as $nombreInvalido) {
        $stmt = $pdo->prepare('UPDATE empresas SET duenoEmpresa = ? WHERE idEmpresa = 4');
        $stmt->execute([$nombreInvalido]);
        $fallo = $request(['id' => cifrarStartup('4')]);
        comprobarStartup($fallo['status'] === 500
            && str_contains($fallo['body'], 'Contacta al administrador.'),
            'No informa que el nombre del dueno registrado es invalido.');
    }
    $stmt = null;
    $pdo->exec("UPDATE empresas SET duenoEmpresa = 'Dueno' WHERE idEmpresa = 4");
    $post['csrf'] = $csrf($response);
    comprobarStartup((int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 1')->fetchColumn() === 1,
        'La consulta no debe completar la configuracion.');
    comprobarStartup($request($get, post: array_replace($post, ['csrf' => 'incorrecto']))['status'] === 403,
        'No rechaza un CSRF incorrecto.');
    foreach ([
        ['nombreEmpresa' => ''], ['nombreEmpresa' => str_repeat('a', 51)],
        ['paisTelefono' => ''], ['paisTelefono' => 'XX'], ['paisTelefono' => ['PE']],
        ['paisTelefono' => 'otro'], ['paisTelefono' => 'otro', 'prefijoOtro' => ['+51']],
        ['paisTelefono' => 'otro', 'prefijoOtro' => '51'],
        ['paisTelefono' => 'otro', 'prefijoOtro' => '+012'], ['paisTelefono' => 'otro', 'prefijoOtro' => '+1234'],
        ['telefonoContacto' => 'abc'], ['telefonoContacto' => '123'], ['telefonoContacto' => '+51 999 888 777'],
        ['telefonoContacto' => str_repeat('9', 28)], ['correoCuenta' => 'no-es-correo'],
        ['correoCuenta' => str_repeat('a', 40) . '@example.test'],
        ['pwd' => 'corta', 'pwdConfirmacion' => 'corta'], ['pwd' => str_repeat('a', 201)],
        ['pwd' => ['invalido']], ['pwdConfirmacion' => ['invalido']],
        ['ingreso' => 'otro'],
    ] as $invalid) {
        $response = $request($get, post: array_replace($post, $invalid));
        comprobarStartup($response['status'] === 422, 'Acepta datos de formulario invalidos.');
        comprobarStartup(!str_contains($response['body'], 'value="ClaveSegura123!"'),
            'Vuelve a mostrar la contrasena en el formulario.');
    }
    comprobarStartup(str_contains($response['body'], 'name="nombreEmpresa" value="Empresa actualizada"')
        && str_contains($response['body'], 'name="telefonoContacto" value="999 888 777"')
        && str_contains($response['body'], 'value="PE" selected'),
        'Un error de validacion debe conservar el nombre, el pais y el telefono ingresados.');
    $postSinConfirmacion = $post;
    unset($postSinConfirmacion['pwdConfirmacion']);
    comprobarStartup($request($get, post: $postSinConfirmacion)['status'] === 422,
        'Debe rechazar la confirmacion de contrasena ausente.');
    foreach (['', 'ClaveDiferente123!'] as $confirmacion) {
        $respuestaConfirmacion = $request($get, post: array_replace($post, ['pwdConfirmacion' => $confirmacion]));
        comprobarStartup($respuestaConfirmacion['status'] === 422
            && str_contains($respuestaConfirmacion['body'], 'Las contrasenas no coinciden.')
            && !str_contains($respuestaConfirmacion['body'], 'value="ClaveSegura123!"')
            && !str_contains($respuestaConfirmacion['body'], 'value="ClaveDiferente123!"')
            && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 1')->fetchColumn() === 1,
            'Una confirmacion distinta no debe mostrar las contrasenas ni completar la empresa.');
    }
    $response = $request($get, post: array_replace($post, [
        'paisTelefono' => 'otro', 'prefijoOtro' => '+44', 'nombreEmpresa' => '',
    ]));
    comprobarStartup($response['status'] === 422
        && str_contains($response['body'], 'value="otro" selected')
        && str_contains($response['body'], 'name="prefijoOtro" value="+44"')
        && str_contains($response['body'], 'name="nombreCuenta" value="&lt;Dueno &amp; cliente&gt;" readonly'),
        'Un error de validacion debe conservar el prefijo personalizado.');
    comprobarStartup((int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn() === 0,
        'Los formularios invalidos no deben crear cuentas.');
    $cookiesAnteriores = $cookies;
    $cookies = [];
    comprobarStartup($request($get, post: $post)['status'] === 403,
        'Acepta un CSRF procedente de otra sesion.');
    $cookies = $cookiesAnteriores;
    $response = $request($get, post: $post);
    comprobarStartup($response['status'] === 303 && $response['location'] === '../login',
        'No dirige al login cuando se elige el ingreso manual.');
    $empresa = $pdo->query('SELECT * FROM empresas WHERE idEmpresa = 1')->fetch(PDO::FETCH_ASSOC);
    $cuenta = $pdo->query('SELECT * FROM cuentas')->fetch(PDO::FETCH_ASSOC);
    comprobarStartup($empresa['nombreEmpresa'] === $post['nombreEmpresa']
        && $empresa['telefonoContacto'] === '+51 ' . $post['telefonoContacto'] && (int) $empresa['inicio'] === 0,
        'No actualiza la empresa y consume el enlace.');
    comprobarStartup($cuenta['nombreCuenta'] === '<Dueno & cliente>'
        && $cuenta['correoCuenta'] === $post['correoCuenta']
        && $cuenta['pwd'] !== $post['pwd'] && password_verify($post['pwd'], $cuenta['pwd']),
        'No crea la cuenta con una contrasena protegida.');
    $vinculo = $pdo->query('SELECT * FROM empresas_cuentas')->fetch(PDO::FETCH_ASSOC);
    comprobarStartup((int) $vinculo['idEmpresa'] === 1
        && (int) $vinculo['idCuenta'] === (int) $cuenta['idCuenta'] && (int) $vinculo['idCargo'] === 1,
        'No vincula la cuenta con la empresa y el cargo 1.');
    $sesion = json_decode($request([], 'sesion.php')['body'], true);
    comprobarStartup(!isset($sesion['usuario_id']), 'El ingreso manual inicia sesion automaticamente.');
    comprobarStartup($request($get, post: $post)['status'] === 404
        && (int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn() === 1,
        'Reutilizar el enlace crea mas cuentas.');

    $getAuto = ['id' => cifrarStartup('3')];
    $post['csrf'] = $csrf($request($getAuto));
    $response = $request($getAuto, post: array_replace($post, [
        'pwd' => 'ClaveIncorrecta', 'pwdConfirmacion' => 'ClaveIncorrecta',
    ]));
    comprobarStartup($response['status'] === 422
        && str_contains($response['body'], 'la contrasena no coincide con la actual'),
        'Debe rechazar la contraseña incorrecta de una cuenta existente.');
    comprobarStartup((int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 3')->fetchColumn() === 1,
        'Una contraseña incorrecta no debe configurar la empresa.');
    $post['correoCuenta'] = 'automatico@example.test';
    $post['ingreso'] = 'automatico';
    $post['paisTelefono'] = 'otro';
    $post['prefijoOtro'] = '+44';
    unset($post['nombreCuenta']);
    $idSesionAnterior = $cookies['PHPSESSID'];
    $response = $request($getAuto, post: $post);
    comprobarStartup($response['status'] === 303 && $response['location'] === '../ModoOrquestista/Orquestista',
        'No dirige al panel cuando se elige ingreso automatico.');
    comprobarStartup($pdo->query('SELECT telefonoContacto FROM empresas WHERE idEmpresa = 3')->fetchColumn() === '+44 999 888 777',
        'No guarda el telefono con el prefijo personalizado.');
    $sesion = json_decode($request([], 'sesion.php')['body'], true);
    comprobarStartup((int) $sesion['empresa_id'] === 3 && $sesion['nombre'] === 'Dueno'
        && (int) $sesion['usuario_id'] > 0 && isset($sesion['ultima_actividad'])
        && $sesion['huella'] === hash('sha256', 'OpenDoorsStartupTest')
        && $cookies['PHPSESSID'] !== $idSesionAnterior && !isset($sesion['startup_csrf']),
        'No establece una sesion segura para el nuevo anfitrion.');

    $pdo->exec('INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado) VALUES (3, 1, 1)');
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (3, 3, 'Local del anfitrion', 'Direccion del anfitrion', 1)");
    $pdo->exec("INSERT INTO microcontroladores (idMicrocontrolador, idLocal, idEmpresa, ultimaConsulta, habilitado)
        VALUES (200, 3, 3, datetime('now'), 1)");
    $insertarVigencia = $pdo->prepare('INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES (?, 3, 3, ?, ?)');
    $horaUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    foreach ([
        ['VigenciaActual', '-1 hour', '+1 hour', true],
        ['VigenciaFutura', '+4 hours', '+6 hours', false],
        ['VigenciaVencida', '-2 hours', '-1 hour', false],
    ] as [$tokenVigencia, $desde, $hasta, $vigente]) {
        $insertarVigencia->execute([$tokenVigencia, $horaUtc->modify($desde)->format('Y-m-d H:i:s'),
            $horaUtc->modify($hasta)->format('Y-m-d H:i:s')]);
        $respuesta = $request([], 'accesoPuerta', post: ['accion' => 'validar', 'token' => $tokenVigencia]);
        comprobarStartup((json_decode($respuesta['body'], true)['valido'] ?? null) === $vigente,
            'La página pública no comprueba la vigencia en UTC.');
        if (!$vigente) {
            $respuesta = $request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => $tokenVigencia]);
            comprobarStartup($respuesta['status'] === 403, 'La API aceptó una orden fuera de vigencia.');
        }
    }
    $idsVigencia = $pdo->query("SELECT token, idAcceso FROM accesos WHERE token IN ('VigenciaActual', 'VigenciaFutura')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $pdo->exec("INSERT INTO soporte VALUES (1, '+51987654321')");
    $pdo->exec('UPDATE modulos SET habilitado = 0 WHERE idModulo = 1');
    foreach (['empresa-3/modulo-1/deshabilitado', 'empresa-3/configuracion/modulo-1/deshabilitado'] as $seccionBloqueada) {
        $bloqueado = $request(['seccion' => $seccionBloqueada], 'ModoOrquestista/Orquestista');
        comprobarStartup($bloqueado['status'] === 200
            && str_contains($bloqueado['body'], 'El módulo ha sido deshabilitado y no se puede usar.')
            && str_contains($bloqueado['body'], 'https://wa.me/51987654321')
            && !str_contains($bloqueado['body'], 'OpenDoors/Dashboard/resumen')
            && !str_contains($bloqueado['body'], '<iframe'),
            'El menú y Configuración deben bloquear el módulo globalmente y ofrecer soporte.');
    }
    foreach (['ModoOrquestista/OpenDoors/Dashboard/resumen',
        'ModoOrquestista/Configuracion/OpenDoors/locales.php', 'accesoPuerta'] as $rutaBloqueada) {
        $bloqueado = $request(['token' => 'VigenciaActual'], $rutaBloqueada);
        comprobarStartup($bloqueado['status'] === 403
            && str_contains($bloqueado['body'], 'https://wa.me/51987654321'),
            'Una página directa o enlace público no debe permitir usar un módulo deshabilitado.');
    }
    $estadoAnteriorModulo = $pdo->query('SELECT * FROM microcontroladores ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC);
    foreach ([
        ['accesoPuerta', ['accion' => 'validar', 'token' => 'VigenciaActual']],
        ['ApiSystem/ordenDeApertura_porLinkAcceso', ['token' => 'VigenciaActual']],
        ['ApiSystem/api_restore', ['cifrado' => cifrarStartup('200')]],
    ] as [$rutaBloqueada, $postBloqueado]) {
        $bloqueado = $request([], $rutaBloqueada, post: $postBloqueado);
        $datosBloqueados = json_decode($bloqueado['body'], true);
        comprobarStartup($bloqueado['status'] === 403
            && ($datosBloqueados['error'] ?? '') === 'modulo_deshabilitado'
            && ($datosBloqueados['soporte'] ?? '') === 'https://wa.me/51987654321',
            'Las API deben rechazar el módulo deshabilitado con JSON y contacto de soporte.');
    }
    foreach (['ApiSystem/api_microcontrolador', 'ApiSystem/api_board'] as $rutaBloqueada) {
        comprobarStartup($request(['cifrado' => cifrarStartup('200')], $rutaBloqueada)['status'] === 403,
            'Las API de consulta y legado deben respetar la deshabilitación global.');
    }
    comprobarStartup($request(['confirmacion' => 'invalida', 'estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada')['status'] === 403
        && $pdo->query('SELECT * FROM microcontroladores ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC) === $estadoAnteriorModulo
        && (int) $pdo->query("SELECT ejecutado FROM accesos WHERE token = 'VigenciaActual'")->fetchColumn() === 0,
        'El bloqueo no debe modificar dispositivos ni consumir accesos.');
    $pdo->exec('DELETE FROM soporte');
    comprobarStartup(str_contains($request(['token' => 'VigenciaActual'], 'accesoPuerta')['body'],
        'El contacto de WhatsApp de soporte no está disponible'),
        'Debe informar si falta el teléfono de soporte, sin inventar un enlace.');
    $pdo->exec("UPDATE empresas_modulos SET licenciaExpira = '2000-01-01' WHERE idEmpresa = 3 AND idModulo = 1");
    $bloqueado = $request(['seccion' => 'empresa-3/modulo-1/deshabilitado'], 'ModoOrquestista/Orquestista');
    comprobarStartup(str_contains($bloqueado['body'], 'El módulo ha sido deshabilitado y no se puede usar.')
        && !str_contains($bloqueado['body'], 'La licencia del módulo expiró.'),
        'La deshabilitación global debe tener prioridad sobre una licencia vencida.');
    $pdo->exec("UPDATE empresas_modulos SET licenciaExpira = '2099-12-31 00:00:00' WHERE idEmpresa = 3 AND idModulo = 1");
    $pdo->exec('UPDATE modulos SET habilitado = 1 WHERE idModulo = 1');
    $pdo->exec('ALTER TABLE modulos RENAME TO modulos_no_disponibles');
    $falloEstadoModulo = $request([], 'ApiSystem/api_microcontrolador');
    comprobarStartup($falloEstadoModulo['status'] === 503
        && (json_decode($falloEstadoModulo['body'], true)['ok'] ?? true) === false,
        'Un fallo al validar el módulo debe bloquear la API y responder un error explícito.');
    $pdo->exec('ALTER TABLE modulos_no_disponibles RENAME TO modulos');
    comprobarStartup($request([], 'ModoOrquestista/OpenDoors/Dashboard/resumen')['status'] === 200
        && (json_decode($request([], 'accesoPuerta', post: ['accion' => 'validar', 'token' => 'VigenciaActual'])['body'], true)['valido'] ?? false),
        'Rehabilitar el módulo debe restablecer el acceso sin reiniciar sesión.');
    $pdo->exec("UPDATE empresas_modulos SET licenciaExpira = datetime('now', '-1 day') WHERE idEmpresa = 3 AND idModulo = 1");
    $cookiesConModuloVencido = $cookies;
    $cookies = [];
    $loginModuloVencido = $request([], 'login', post: [
        'usuario' => 'automatico@example.test', 'password' => 'ClaveSegura123!',
        'csrf' => $csrf($request([], 'login')),
    ]);
    comprobarStartup($loginModuloVencido['location'] === 'ModoOrquestista/Orquestista'
        && $request([], 'ModoOrquestista/Orquestista')['status'] === 200
        && $request([], 'ModoOrquestista/OpenDoors/Dashboard/resumen')['status'] === 403,
        'Una licencia de modulo vencida no debe impedir el inicio de sesion, pero si su panel.');
    $cookies = $cookiesConModuloVencido;
    comprobarStartup($request([], 'ModoOrquestista/OpenDoors/Dashboard/resumen')['status'] === 403
        && !str_contains($request([], 'ModoOrquestista/Orquestista')['body'], 'empresa-3/puertas-prueba/dashboard')
        && str_contains($request([], 'ModoOrquestista/Orquestista')['body'], 'La licencia del módulo expiró.')
        && (json_decode($request([], 'accesoPuerta', post: ['accion' => 'validar', 'token' => 'VigenciaActual'])['body'], true)['valido'] ?? false),
        'La licencia vencida debe bloquear el panel sin bloquear accesos públicos.');
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador = 200');
    $pdo->exec("UPDATE empresas_modulos SET licenciaExpira = date('now') || ' 00:00:00' WHERE idEmpresa = 3 AND idModulo = 1");
    comprobarStartup($request([], 'ModoOrquestista/OpenDoors/Dashboard/resumen')['status'] === 200,
        'La licencia debe permanecer vigente durante todo el día de vencimiento.');
    $pdo->exec("UPDATE empresas_modulos SET licenciaExpira = '2099-12-31 00:00:00' WHERE idEmpresa = 3 AND idModulo = 1");
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible) VALUES
        (701, 3, 'Casa <nueva>', 'Calle & 10', 1),
        (702, 3, 'Local anterior', 'Calle anterior', 0),
        (703, 3, 'Local no visible sin accesos', 'Calle oculta', 0),
        (704, 1, 'Local otra empresa', 'Calle privada', 1)");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('FiltroHistorico', 702, 3, '2000-01-01 00:00:00', '2099-12-31 23:59:59')");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta, eliminado)
        VALUES ('FiltroOculto', 703, 3, '2000-01-01 00:00:00', '2099-12-31 23:59:59', 1)");
    $idOculto = (int) $pdo->query("SELECT idAcceso FROM accesos WHERE token = 'FiltroOculto'")->fetchColumn();
    foreach (['listarAccesos', 'busquedaAccesoRevocar'] as $vistaVigencia) {
        $respuesta = $request([], 'ModoOrquestista/OpenDoors/Accesos/' . $vistaVigencia);
        $idActual = (int) $idsVigencia['VigenciaActual'];
        $idFuturo = (int) $idsVigencia['VigenciaFutura'];
        comprobarStartup(preg_match('~<tr\b[^>]*>\s*<td>(?:<a\b[^>]*>)?' . $idActual . '(?:</a>)?</td>(?:(?!</tr>).)*<td class="si">Sí</td>~s', $respuesta['body']) === 1
            && preg_match('~<tr\b[^>]*>\s*<td>(?:<a\b[^>]*>)?' . $idFuturo . '(?:</a>)?</td>(?:(?!</tr>).)*<td class="no">No</td>~s', $respuesta['body']) === 1,
            'El listado no coincide con la vigencia mostrada al huésped.');
        comprobarStartup(!str_contains($respuesta['body'], 'VigenciaActual')
            && !str_contains($respuesta['body'], '<th>Token</th>')
            && !str_contains($respuesta['body'], 'id="f-token"')
            && str_contains($respuesta['body'], 'id="f-ejecutado" data-col="5"')
            && str_contains($respuesta['body'], 'id="f-habilitado" data-col="6"')
            && str_contains($respuesta['body'], 'id="f-enrango" data-col="7"'),
            'El listado debe ocultar el token y conservar los índices de los demás filtros.');
        comprobarStartup(preg_match('~<tr\b[^>]*>\s*<td>(?:<a\b[^>]*>)?' . $idOculto . '(?:</a>)?</td>~s', $respuesta['body']) === 0,
            'Un acceso con eliminado = 1 aparece en ' . $vistaVigencia . '.');
        if ($vistaVigencia === 'listarAccesos') {
            comprobarStartup(str_contains($respuesta['body'], 'id="f-local" data-col="3"')
                && str_contains($respuesta['body'], 'role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="opciones-local"')
                && str_contains($respuesta['body'], 'id="abrir-locales"')
                && str_contains($respuesta['body'], 'role="listbox"')
                && substr_count($respuesta['body'], '>Local del anfitrion - Direccion del anfitrion</li>') === 1
                && str_contains($respuesta['body'], '>Casa &lt;nueva&gt; - Calle &amp; 10</li>')
                && !str_contains($respuesta['body'], '>Local anterior - Calle anterior</li>')
                && str_contains($respuesta['body'], 'id="op-local-todos"')
                && str_contains($respuesta['body'], 'data-busqueda="Local del anfitrion - Direccion del anfitrion"')
                && !str_contains($respuesta['body'], 'Local no visible sin accesos')
                && !str_contains($respuesta['body'], 'Local otra empresa'),
                'El combo debe cargar locales de la empresa con direccion, sin duplicados y escapados.');
        }
    }
    $edicionVisible = $request(['id' => (string) $idsVigencia['VigenciaActual']], 'ModoOrquestista/OpenDoors/Accesos/vetanaDelAcceso');
    $csrfAcceso = $csrf($edicionVisible);
    foreach (['vetanaDelAcceso', 'revocarAcceso'] as $vistaAcceso) {
        $rutaAcceso = 'ModoOrquestista/OpenDoors/Accesos/' . $vistaAcceso;
        $oculto = $request(['id' => (string) $idOculto], $rutaAcceso);
        $postOculto = $request(['id' => (string) $idOculto], $rutaAcceso, post: [
            'csrf' => $csrfAcceso, 'accion' => 'actualizar', 'id_local' => '3',
            'activo_desde' => '2025-01-01T00:00', 'activo_hasta' => '2026-01-01T00:00',
        ]);
        comprobarStartup(str_contains($oculto['body'], 'Acceso no encontrado')
            && str_contains($postOculto['body'], 'Acceso no encontrado')
            && !str_contains($oculto['body'], 'FiltroOculto')
            && (int) $pdo->query("SELECT habilitado FROM accesos WHERE token = 'FiltroOculto'")->fetchColumn() === 1
            && $pdo->query("SELECT activoHasta FROM accesos WHERE token = 'FiltroOculto'")->fetchColumn() === '2099-12-31 23:59:59',
            'Una ficha directa no debe mostrar ni modificar un acceso oculto: ' . $vistaAcceso);
    }
    $toggleOculto = $request(['id' => (string) $idOculto], 'ModoOrquestista/OpenDoors/Accesos/vetanaDelAcceso',
        post: ['csrf' => $csrfAcceso, 'accion' => 'toggle']);
    comprobarStartup(str_contains($toggleOculto['body'], 'Acceso no encontrado')
        && (int) $pdo->query("SELECT habilitado FROM accesos WHERE token = 'FiltroOculto'")->fetchColumn() === 1,
        'No debe permitirse cambiar el estado de un acceso oculto desde edición.');
    $pdo->exec("DELETE FROM accesos WHERE token IN ('FiltroHistorico', 'FiltroOculto')");
    $pdo->exec('DELETE FROM locales WHERE idLocal IN (701, 702, 703, 704)');
    $respuesta = $request([], 'ModoOrquestista/OpenDoors/Dashboard/resumen');
    foreach (['Accesos vigentes', 'Próximos accesos', 'Accesos sin usar'] as $etiqueta) {
        comprobarStartup(str_contains($respuesta['body'], '<div class="n">1</div><div class="t">' . $etiqueta . '</div>'),
            'El dashboard no clasifica los accesos por su horario local.');
    }
    $pdo->exec("DELETE FROM accesos WHERE token IN ('VigenciaActual', 'VigenciaFutura', 'VigenciaVencida')");
    unset($insertarVigencia);
    $vistaDispositivos = 'ModoOrquestista/OpenDoors/Microcontroladores/verEstado';
    $response = $request([], $vistaDispositivos);
    comprobarStartup(str_contains($response['body'], 'Tu empresa no tiene dispositivos de apertura registrados.'),
        'No informa cuando la empresa no tiene dispositivos.');
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (4, 3, 'Local <especial>', 'Direccion', 1)");
    $pdo->exec("INSERT INTO microcontroladores VALUES
        (101, 3, 3, datetime('now'), '2025-01-02 03:04:05', 1, 27, 2),
        (102, 4, 3, NULL, NULL, 0, 0, 0),
        (103, 1, 1, datetime('now'), NULL, 1, 5, 0)");
    $dashboard = 'ModoOrquestista/OpenDoors/Dashboard/resumen';
    $pdo->exec("UPDATE locales SET zonaHoraria = 'Asia/Tokyo' WHERE idLocal = 3");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = '2025-01-02 12:00:00' WHERE idMicrocontrolador = 101");
    $resumen = $request([], $dashboard);
    comprobarStartup($resumen['status'] === 200
        && str_contains($resumen['body'], '<div class="t">Lugares habilitados</div>')
        && str_contains($resumen['body'], '<h2>Dispositivo(s) de local(es)</h2>')
        && str_contains($resumen['body'], '<th>Local</th><th>Estado</th><th>Última consulta</th><th>Última apertura</th>')
        && str_contains($resumen['body'], '<td>Local del anfitrion (Asia/Tokyo)</td>')
        && str_contains($resumen['body'], 'datetime="2025-01-02T12:00:00Z">02/01/2025 21:00:00</time>')
        && str_contains($resumen['body'], 'datetime="2025-01-02T03:04:05Z">02/01/2025 12:04:05</time>')
        && substr_count($resumen['body'], '<td>—</td>') === 2
        && !str_contains($resumen['body'], '<h2>Aperturas por local</h2>'),
        'El resumen no muestra ambas fechas en la zona del local o los valores vacíos.');
    $pdo->exec("UPDATE locales SET zonaHoraria = 'America/Los_Angeles' WHERE idLocal = 3");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = '2025-07-02 12:00:00', ultimaApertura = '2025-07-02 14:34:56' WHERE idMicrocontrolador = 101");
    $datosDashboard = $request(['datos' => 'dispositivos'], $dashboard);
    $fragmentoDashboard = json_decode($datosDashboard['body'], true)['dispositivos'] ?? '';
    comprobarStartup($datosDashboard['status'] === 200
        && str_contains($fragmentoDashboard, '<td>Local del anfitrion (America/Los_Angeles)</td>')
        && str_contains($fragmentoDashboard, 'datetime="2025-07-02T12:00:00Z">02/07/2025 05:00:00</time>')
        && str_contains($fragmentoDashboard, 'datetime="2025-07-02T14:34:56Z">02/07/2025 07:34:56</time>')
        && !str_contains($fragmentoDashboard, 'Local de prueba')
        && !str_contains($fragmentoDashboard, '<!DOCTYPE'),
        'La actualización de dispositivos no aplica la zona y horario de verano del local o incluye datos ajenos.');
    $localAnterior = $pdo->query('SELECT habilitado, accionar FROM locales WHERE idLocal = 3')->fetch(PDO::FETCH_ASSOC);
    $microAnterior = $pdo->query('SELECT ultimaConsulta, cantidadAperturasExitosas, cantidadAperturasFallidas
        FROM microcontroladores WHERE idMicrocontrolador = 101')->fetch(PDO::FETCH_ASSOC);
    $pdo->exec("UPDATE locales SET habilitado = 0, accionar = 1 WHERE idLocal = 3");
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (300, 3, 'Local sin dispositivo', 'Direccion', 1)");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now'),
        cantidadAperturasExitosas = 31, cantidadAperturasFallidas = 7 WHERE idMicrocontrolador = 101");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta, ejecutado, habilitado) VALUES
        ('DashboardVigente', 3, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 0, 1),
        ('DashboardFuturo', 3, 3, datetime('now', '+2 hours'), datetime('now', '+3 hours'), 0, 1),
        ('DashboardUsado', 3, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 1, 1),
        ('DashboardRevocado', 3, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 0, 0),
        ('DashboardAjeno', 1, 1, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 0, 1)");
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (301, 3, 'Local no visible dashboard', 'Direccion', 0)");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta, ejecutado, habilitado, eliminado) VALUES
        ('DashboardOcultoVigente', 301, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 0, 1, 0),
        ('DashboardOcultoFuturo', 301, 3, datetime('now', '+2 hours'), datetime('now', '+3 hours'), 0, 1, 0),
        ('DashboardOcultoUsado', 301, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 1, 1, 0),
        ('DashboardOcultoRevocado', 301, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'), 0, 0, 0),
        ('DashboardOcultoVencido', 301, 3, datetime('now', '-2 hours'), datetime('now', '-1 hour'), 0, 1, 0)");
    $insertarNoUsado = $pdo->prepare("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES (?, 3, 3, datetime('now', '-2 hours'), datetime('now', '-1 hour'))");
    foreach (range(1, 6) as $i) {
        $insertarNoUsado->execute(['DashboardVencido' . $i]);
    }
    $resumenCompleto = $request([], $dashboard);
    comprobarStartup($resumenCompleto['status'] === 200
        && str_contains($resumenCompleto['body'], '<div class="n">1</div><div class="t">Accesos usados</div>')
        && str_contains($resumenCompleto['body'], 'Accesos que no se usaron (últimos 5 de 6)')
        && !str_contains($resumenCompleto['body'], 'Local oculto dashboard'),
        'El resumen inicial incluye accesos ocultos.');
    $ultimaActividad = json_decode($request([], 'sesion.php')['body'], true)['ultima_actividad'];
    $datosResumen = $request(['datos' => 'resumen'], $dashboard);
    $fragmentoResumen = json_decode($datosResumen['body'], true)['resumen'] ?? '';
    $desfaseResumen = (new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles')))->format('P');
    comprobarStartup(str_contains($fragmentoResumen, ' | UTC ' . $desfaseResumen),
        'El resumen debe mostrar el desfase UTC completo de los accesos.');
    foreach ([
        '2/3' => 'Lugares habilitados',
        '1/2' => 'Dispositivos activos',
        '1' => 'Accesos vigentes',
        '31' => 'Aperturas exitosas',
        '7' => 'Aperturas fallidas',
        '6' => 'Accesos sin usar',
    ] as $valor => $titulo) {
        comprobarStartup(str_contains($fragmentoResumen, '<div class="n">' . $valor . '</div><div class="t">' . $titulo . '</div>'),
            'El resumen actualizado no refleja ' . $titulo . '.');
    }
    foreach (['Próximos accesos', 'Accesos usados'] as $titulo) {
        comprobarStartup(str_contains($fragmentoResumen, '<div class="n">1</div><div class="t">' . $titulo . '</div>'),
            'El resumen actualizado no refleja ' . $titulo . '.');
    }
    comprobarStartup($datosResumen['status'] === 200
        && str_contains($fragmentoResumen, '<h2>Próximas llegadas</h2>')
        && str_contains($fragmentoResumen, '<span class="chip ahora">Vigente</span>')
        && str_contains($fragmentoResumen, '<span class="chip luego">Próximo</span>')
        && str_contains($fragmentoResumen, 'Accesos que no se usaron (últimos 5 de 6)')
        && str_contains($fragmentoResumen, 'Hay 1 orden(es) de apertura')
        && str_contains($fragmentoResumen, 'Local sin dispositivo')
        && str_contains($fragmentoResumen, '1 acceso(s) revocado(s) sin usar.')
        && !str_contains($fragmentoResumen, 'Local oculto dashboard')
        && str_contains($fragmentoResumen, '<td class="a">Activo</td>')
        && !str_contains($fragmentoResumen, 'Local de prueba')
        && !str_contains($fragmentoResumen, '<!DOCTYPE')
        && json_decode($request([], 'sesion.php')['body'], true)['ultima_actividad'] === $ultimaActividad,
        'La actualización completa no refleja secciones y alertas, filtra otra empresa o prolonga la sesión.');
    $pdo->exec("UPDATE locales SET habilitado = 1, accionar = 0 WHERE idLocal = 3");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now', '-16 seconds') WHERE idMicrocontrolador = 101");
    $pdo->exec("UPDATE accesos SET ejecutado = 1 WHERE token = 'DashboardVigente'");
    $pdo->exec('DELETE FROM locales WHERE idLocal = 300');
    $datosActualizados = json_decode($request(['datos' => 'resumen'], $dashboard)['body'], true)['resumen'] ?? '';
    comprobarStartup(str_contains($datosActualizados, '<div class="n">2/2</div><div class="t">Lugares habilitados</div>')
        && str_contains($datosActualizados, '<div class="n">0/2</div><div class="t">Dispositivos activos</div>')
        && str_contains($datosActualizados, '<div class="n">0</div><div class="t">Accesos vigentes</div>')
        && str_contains($datosActualizados, '<div class="n">2</div><div class="t">Accesos usados</div>')
        && str_contains($datosActualizados, 'no responde.')
        && !str_contains($datosActualizados, 'Hay 1 orden(es) de apertura')
        && !str_contains($datosActualizados, 'Local sin dispositivo'),
        'La segunda actualización no refleja cambios ni elimina alertas obsoletas.');
    $pdo->exec("DELETE FROM accesos WHERE token LIKE 'Dashboard%'");
    $pdo->exec('DELETE FROM locales WHERE idLocal = 301');
    $restaurarLocal = $pdo->prepare('UPDATE locales SET habilitado = ?, accionar = ? WHERE idLocal = 3');
    $restaurarLocal->execute([$localAnterior['habilitado'], $localAnterior['accionar']]);
    $restaurarMicro = $pdo->prepare('UPDATE microcontroladores SET ultimaConsulta = ?,
        cantidadAperturasExitosas = ?, cantidadAperturasFallidas = ? WHERE idMicrocontrolador = 101');
    $restaurarMicro->execute([$microAnterior['ultimaConsulta'], $microAnterior['cantidadAperturasExitosas'],
        $microAnterior['cantidadAperturasFallidas']]);
    unset($insertarNoUsado, $restaurarLocal, $restaurarMicro);
    touch($marcaConexion);
    comprobarStartup($request(['datos' => 'resumen'], $dashboard)['status'] === 503,
        'Un error de base de datos no debe devolver un resumen aparentemente válido.');
    $inicioFallido = $request([], $dashboard);
    comprobarStartup(str_contains($inicioFallido['body'], 'No se pudo cargar el resumen.')
        && str_contains($inicioFallido['body'], "url.searchParams.set('datos', 'resumen')"),
        'El resumen no permite recuperarse tras un error inicial de base de datos.');
    unlink($marcaConexion);
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 0 WHERE idEmpresa = 3 AND idModulo = 1');
    comprobarStartup($request(['datos' => 'resumen'], $dashboard)['status'] === 403,
        'La actualización completa no verifica que el módulo esté habilitado.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 1 WHERE idEmpresa = 3 AND idModulo = 1');
    $cookiesDashboard = $cookies;
    $cookies = [];
    comprobarStartup($request(['datos' => 'dispositivos'], $dashboard)['status'] === 401,
        'La actualización de dispositivos del dashboard requiere sesión.');
    comprobarStartup($request(['datos' => 'resumen'], $dashboard)['status'] === 401,
        'La actualización completa del dashboard requiere sesión.');
    $cookies = $cookiesDashboard;
    $pdo->exec("UPDATE locales SET zonaHoraria = 'America/Guayaquil' WHERE idLocal = 3");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now'), ultimaApertura = '2025-01-02 03:04:05' WHERE idMicrocontrolador = 101");
    $actividad = $request(['embed' => '1'], 'ModoOrquestista/OpenDoors/Microcontroladores/verActividad');
    preg_match_all('~<article class="tarjeta">(.*?)</article>~s', $actividad['body'], $tarjetas);
    comprobarStartup($actividad['status'] === 200 && count($tarjetas[1]) === 2
        && !str_contains($actividad['body'], '<table')
        && str_contains($tarjetas[1][0], '<h2>Dispositivo de Local del anfitrion</h2>')
        && str_contains($tarjetas[1][0], '<dt>Local</dt><dd>Local del anfitrion</dd>')
        && str_contains($tarjetas[1][0], '<dt>Dirección</dt><dd>Direccion del anfitrion</dd>')
        && str_contains($tarjetas[1][0], '<dt>Aperturas exitosas</dt><dd>27</dd>')
        && str_contains($tarjetas[1][0], '<dt>Aperturas fallidas</dt><dd>2</dd>')
        && str_contains($tarjetas[1][1], '<h2>Dispositivo de Local &lt;especial&gt;</h2>')
        && str_contains($tarjetas[1][1], '<dt>Aperturas exitosas</dt><dd>0</dd>'),
        'La actividad no muestra una tarjeta con los datos correspondientes a cada dispositivo de la empresa.');
    $response = $request([], $vistaDispositivos);
    comprobarStartup($response['status'] === 200
        && substr_count($response['body'], '<article class="tarjeta') === 2
        && str_contains($response['body'], 'data-col="0" hidden>101</span>')
        && str_contains($response['body'], 'data-col="0" hidden>102</span>')
        && !str_contains($response['body'], 'data-col="0" hidden>103</span>')
        && str_contains($response['body'], '<h2>Dispositivo de Local del anfitrion</h2>')
        && str_contains($response['body'], '<h2>Dispositivo de Local &lt;especial&gt;</h2>')
        && str_contains($response['body'], 'data-col="5">Activo</dd>')
        && str_contains($response['body'], 'data-col="5">Inactivo</dd>')
        && str_contains($response['body'], 'data-col="6">Sí</dd>')
        && str_contains($response['body'], 'data-col="6">No</dd>')
        && str_contains($response['body'], '<time class="apertura-utc" datetime="2025-01-02T03:04:05Z">2025-01-02 03:04:05 | UTC +00:00</time>')
        && str_contains($response['body'], '<dt>Última apertura</dt><dd>—</dd>'),
        'Las tarjetas no muestran correctamente los dispositivos de la empresa.');
    $sinSesion = $cookies;
    $cookies = [];
    comprobarStartup($request(['datos' => '1'], $vistaDispositivos)['status'] === 401,
        'La actualizacion automatica no debe devolver datos sin sesion.');
    $cookies = $sinSesion;
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = '2025-01-02 12:00:00' WHERE idMicrocontrolador = 101");
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now', '+5 hours') WHERE idMicrocontrolador = 102");
    $actualizacion = $request(['datos' => '1'], $vistaDispositivos);
    $fragmento = json_decode($actualizacion['body'], true)['tarjetas'] ?? '';
    comprobarStartup($actualizacion['status'] === 200
        && substr_count($fragmento, 'data-col="5">Inactivo</dd>') === 2
        && str_contains($fragmento, 'datetime="2025-01-02T12:00:00Z">2025-01-02 12:00:00 | UTC +00:00</time>')
        && str_contains($fragmento, '<time class="apertura-utc" datetime="2025-01-02T03:04:05Z">2025-01-02 03:04:05 | UTC +00:00</time>')
        && str_contains($fragmento, '<h2>Dispositivo de Local &lt;especial&gt;</h2>')
        && !str_contains($fragmento, '<!DOCTYPE')
        && !str_contains($fragmento, 'data-col="0" hidden>103</span>'),
        'La actualizacion no refleja la desconexion o devuelve contenido ajeno a las tarjetas de la empresa.');
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now') WHERE idMicrocontrolador = 102");
    $actualizacion = $request(['datos' => '1'], $vistaDispositivos);
    $fragmento = json_decode($actualizacion['body'], true)['tarjetas'] ?? '';
    comprobarStartup($actualizacion['status'] === 200
        && substr_count($fragmento, 'data-col="5">Activo</dd>') === 1,
        'La actualizacion no refleja la reconexion del dispositivo.');
    $panel = 'ModoOrquestista/Orquestista';
    $pdo->exec('DELETE FROM empresas_modulos WHERE idEmpresa = 3 AND idModulo = 1');
    $response = $request([], $panel);
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '<strong>Administrar Alojamiento</strong>')
        && !str_contains($response['body'], '<span class="label">Puertas &amp; &lt;Prueba&gt;</span>')
        && !str_contains($response['body'], '<span class="label">GESTALO</span>')
        && str_contains($response['body'], '<span class="label">Soporte</span>'),
        'Muestra modulos de otra empresa o esconde soporte sin modulos asignados.');
    comprobarStartup(preg_match('~<div class="group(?: open)?" data-acordeon-independiente>'
        . '<button[^>]*>(?:(?!</button>).)*<span class="label">Soporte</span>~s', $response['body']) === 1,
        'Soporte debe ser independiente de los menús de empresas.');
    $config = strpos($response['body'], 'href="?seccion=configuracion-cuenta"');
    $logout = strpos($response['body'], 'action="../logout"');
    comprobarStartup($config !== false && $logout !== false && $config < $logout,
        'La configuracion de cuenta no aparece antes de cerrar sesion.');
    $response = $request(['seccion' => 'configuracion-cuenta'], $panel);
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '<strong>Configuración de cuenta</strong>')
        && str_contains($response['body'], '<h2>Configuración de cuenta</h2>'),
        'El enlace no abre la seccion de configuracion de cuenta.');
    $sinModulos = $request([], $panel);
    comprobarStartup(preg_match('~<button[^>]*aria-expanded="true"[^>]*>(?:(?!</button>).)*<span class="label">Empresa actualizada</span>(?:(?!</button>).)*</button>\s*<div class="sub"><ul><li class="sub-vacio">No hay módulos asignados a esta empresa\.~s', $sinModulos['body']) === 1
        && !str_contains($sinModulos['body'], '<span class="label">Configuración</span>'),
        'Una empresa sin módulos debe mostrar el aviso dentro de su menú.');
    $response = $request(['seccion' => 'empresa-3/gestalo/configuracion/locales'], $panel);
    comprobarStartup(!str_contains($response['body'], '<h2>Configuración › GESTALO › Lugares</h2>'),
        'Abre la configuración de Locales sin tener GESTALO asignado.');
    $pdo->exec('INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado) VALUES (3, 1, 1)');
    $unModulo = $request([], $panel);
    comprobarStartup(preg_match('~<div class="group open"><button type="button" class="item-btn empresa" aria-expanded="true">'
        . '(?:(?!</button>).)*<span class="label">Empresa actualizada</span>~s', $unModulo['body']) === 1
        && str_contains($unModulo['body'], '<span class="label">Puertas &amp; &lt;Prueba&gt;</span>'),
        'La empresa única debe abrirse y mostrar su módulo en la pantalla inicial.');
    $otraSeccion = $request(['seccion' => 'configuracion-cuenta'], $panel);
    comprobarStartup(preg_match('~<div class="group"><button type="button" class="item-btn empresa" aria-expanded="false">'
        . '(?:(?!</button>).)*<span class="label">Empresa actualizada</span>~s', $otraSeccion['body']) === 1,
        'La empresa no debe abrirse automáticamente al navegar a otra sección.');
    $pdo->exec('DELETE FROM empresas_modulos WHERE idEmpresa = 3 AND idModulo = 1');
    $pdo->exec('INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado) VALUES (3, 1, 0), (3, 2, 1), (3, 3, 1)');
    $response = $request([], $panel);
    comprobarStartup(str_contains($response['body'], '<span class="label">GESTALO</span>')
        && str_contains($response['body'], '<span class="label">Otro &amp; &lt;modulo&gt;</span>')
        && !str_contains($response['body'], '<span class="label">OpenDoors</span>')
        && !str_contains($response['body'], '<span class="label">Puertas &amp; &lt;Prueba&gt;</span>'),
        'No muestra exclusivamente los modulos habilitados o no escapa sus nombres.');
    $response = $request(['seccion' => 'empresa-3/modulo-2'], $panel);
    comprobarStartup(str_contains($response['body'], '<strong>Empresa actualizada › GESTALO</strong>')
        && str_contains($response['body'], '<h2>Empresa actualizada › GESTALO</h2>')
        && str_contains($response['body'], 'Sección en construcción.'),
        'El modulo sin pagina no muestra su seccion en construccion.');
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/dashboard'], $panel);
    comprobarStartup(!str_contains($response['body'], '<iframe')
        && str_contains($response['body'], '<strong>Administrar Alojamiento</strong>'),
        'Muestra una seccion del menu OpenDoors sin el modulo asignado.');
    $sinCarpeta = $request(['seccion' => 'empresa-3/modulo-3'], $panel);
    comprobarStartup(str_contains($sinCarpeta['body'], 'Módulo no disponible.'),
        'Un módulo habilitado sin carpeta debe mostrarse como no disponible.');
    mkdir($tmp . '/Modulos/ModuloPrueba/Nucleo', 0777, true);
    file_put_contents($tmp . '/Modulos/ModuloPrueba/menuLateral.php', <<<'PHP'
<?php
return static fn(array $modulo, string $nombreWeb): array => [
    'principal' => ['ModuloPrueba', 'M0 0', [['Prueba', null, '../Modulos/ModuloPrueba/Nucleo/pagina.php', 'prueba']], null, 'modulo-prueba'],
    'configuracion' => ['ModuloPrueba', [['Ajustes', null, null, 'ajustes']], null, 'modulo-prueba', 'M0 0'],
];
PHP);
    file_put_contents($tmp . '/Modulos/ModuloPrueba/Nucleo/pagina.php', '<?php echo "Modulo funcional";');
    $pdo->exec("INSERT INTO modulos (idModulo, nombreModulo) VALUES (4, 'ModuloPrueba')");
    $pdo->exec('INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado) VALUES (3, 4, 1)');
    $response = $request(['seccion' => 'empresa-3/modulo-prueba/prueba'], $panel);
    comprobarStartup(str_contains($response['body'], 'src="../Modulos/ModuloPrueba/Nucleo/pagina.php?empresa=3&amp;embed=1"')
        && str_contains($response['body'], 'empresa-3/modulo-prueba/configuracion/ajustes')
        && $request([], 'Modulos/ModuloPrueba/Nucleo/pagina.php')['body'] === 'Modulo funcional',
        'Un módulo nuevo habilitado no carga sus menús y página sin cambios en Orquestista.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 0 WHERE idEmpresa = 3 AND idModulo = 4');
    comprobarStartup(!str_contains($request([], $panel)['body'], 'modulo-prueba/prueba'),
        'Un módulo deshabilitado aparece en el menú.');
    $pdo->exec("UPDATE modulos SET nombreModulo = 'moduloprueba' WHERE idModulo = 4");
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 1 WHERE idEmpresa = 3 AND idModulo = 4');
    $response = $request(['seccion' => 'empresa-3/modulo-4'], $panel);
    comprobarStartup(str_contains($response['body'], 'Módulo no disponible.')
        && !str_contains($response['body'], 'modulo-prueba/prueba'),
        'La carpeta del módulo debe coincidir exactamente, incluidas mayúsculas.');
    $pdo->exec('DELETE FROM empresas_modulos WHERE idEmpresa = 3 AND idModulo = 4');
    $pdo->exec('DELETE FROM modulos WHERE idModulo = 4');
    comprobarStartup($request([], 'Modulos/OpenDoors/menuLateral.php')['status'] === 403
        && $request([], 'Modulos/OpenDoors/Nucleo/util/db.php')['status'] === 403
        && $request([], 'Modulos/GESTALO/Nucleo/util/db.php')['status'] === 403,
        'Los archivos internos del módulo no deben publicarse por HTTP.');
    comprobarStartup($request([], 'vendor/autoload.php')['status'] === 403
        && $request([], 'composer.json')['status'] === 403
        && $request([], 'composer.lock')['status'] === 403,
        'Las dependencias y sus manifiestos no deben publicarse por HTTP.');
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/configuracion/locales'], $panel);
    $listaConfig = 'ModoOrquestista/Configuracion/OpenDoors/locales.php';
    $editarConfig = 'ModoOrquestista/Configuracion/OpenDoors/configuracionLocal.php';
    comprobarStartup(!str_contains($response['body'], 'Configuracion/OpenDoors/locales.php?embed=1')
        && $request([], $listaConfig)['status'] === 403
        && $request(['id' => '3'], $editarConfig)['status'] === 403,
        'Abre la configuración de Locales con OpenDoors deshabilitado.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 1 WHERE idEmpresa = 3 AND idModulo = 1');
    $pdo->exec("UPDATE modulos SET nombreModulo = 'opendoors' WHERE idModulo = 1");
    comprobarStartup($request([], $listaConfig)['status'] === 403
        && str_contains($request(['seccion' => 'empresa-3/modulo-1'], $panel)['body'], 'Módulo no disponible.'),
        'La configuración y el menú deben respetar las mayúsculas del nombre del módulo.');
    $pdo->exec("UPDATE modulos SET nombreModulo = 'OpenDoors' WHERE idModulo = 1");
    $response = $request([], $panel);
    comprobarStartup(preg_match('~<li class="group"><button type="button" class="item-btn" [^>]*aria-expanded="false">'
        . '(?:(?!</button>).)*<span class="label">Puertas &amp; &lt;Prueba&gt;</span>~s', $response['body']) === 1,
        'Los módulos de la empresa no deben abrirse automáticamente.');
    comprobarStartup(str_contains($response['body'], '<path d="M3 10h18v11H3zm2-6h14v4H5zm4 9h6v8H9z"/></svg><span class="label">Lugares</span>')
        && str_contains($response['body'], '<b>Lugares</b>')
        && str_contains($response['body'], '<script src="../Modulos/OpenDoors/menuLateral.js"></script>')
        && str_contains($response['body'], 'data-lista-id="opendoors-lugares-3"'),
        'El menú principal debe mostrar Lugares con su icono original.');
    comprobarStartup(str_contains($response['body'], '<span class="label">Configuración</span>')
        && str_contains($response['body'], 'href="?seccion=empresa-3/puertas-prueba/configuracion/locales"')
        && str_contains($response['body'], 'href="?seccion=empresa-3/gestalo/configuracion/locales"')
        && str_contains($response['body'], 'empresa-3/modulo-3/configuracion')
        && str_contains($response['body'], '<span class="label">Otro &amp; &lt;modulo&gt;</span>'),
        'Cada módulo debe incluir su propio submenú Configuración.');
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/configuracion/locales'], $panel);
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '<strong>Empresa actualizada › Puertas &amp; &lt;Prueba&gt; › Configuración › Lugares</strong>')
        && str_contains($response['body'], 'src="Configuracion/OpenDoors/locales.php?empresa=3&amp;embed=1"'),
        'El enlace Locales abre la configuración dentro de su módulo.');
    $enlaceAnterior = $request(['seccion' => 'configuracion/opendoors/locales'], $panel);
    comprobarStartup($enlaceAnterior['status'] === 302
        && rawurldecode($enlaceAnterior['location']) === '?seccion=empresa-3/puertas-prueba/configuracion/locales',
        'Un enlace anterior de una empresa debe redirigir a la nueva organización.');
    $lista = $request(['embed' => '1'], $listaConfig);
    $empresaConfig = htmlspecialchars($pdo->query('SELECT nombreEmpresa FROM empresas WHERE idEmpresa = 3')->fetchColumn(), ENT_QUOTES, 'UTF-8');
    comprobarStartup($lista['status'] === 200
        && str_contains($lista['body'], '<h1>Configuración › OpenDoors › Lugares</h1>')
        && str_contains($lista['body'], 'href="configuracionLocal.php?id=3&amp;embed=1"')
        && str_contains($lista['body'], '<h2>Local del anfitrion</h2>')
        && str_contains($lista['body'], '<dt>Dirección</dt><dd>Direccion del anfitrion</dd>')
        && str_contains($lista['body'], '<dt>Zona horaria</dt><dd>America/Guayaquil</dd>')
        && str_contains($lista['body'], '<dt>Empresa</dt><dd>' . $empresaConfig . '</dd>')
        && str_contains($lista['body'], '<dt>Visible en OpenDoors</dt><dd>Sí</dd>')
        && str_contains($lista['body'], '<h2>Local &lt;especial&gt;</h2>')
        && !str_contains($lista['body'], 'Local de prueba'),
        'El listado no presenta los datos esperados o incluye locales de otra empresa.');
    $idConfig = ['id' => '3', 'embed' => '1'];
    $formConfig = $request($idConfig, $editarConfig);
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('LocalNoVisible', 3, 3, datetime('now', '-1 hour'), datetime('now', '+1 hour'))");
    comprobarStartup($formConfig['status'] === 200
        && str_contains($formConfig['body'], 'name="nombreLocal" value="Local del anfitrion"')
        && str_contains($formConfig['body'], 'name="direccionLocal" value="Direccion del anfitrion"')
        && str_contains($formConfig['body'], '<option value="America/Guayaquil" selected>')
        && str_contains($formConfig['body'], 'id="nombreEmpresa" value="' . $empresaConfig . '" readonly')
        && str_contains($formConfig['body'], '<option value="1" selected>Sí</option>')
        && str_contains($formConfig['body'], 'href="locales.php?embed=1">← Volver a Lugares</a>'),
        'El formulario no precarga el local seleccionado o pierde la navegación embebida.');
    $cambiosConfig = [
        'csrf' => $csrf($formConfig), 'nombreLocal' => 'Casa & Mar', 'direccionLocal' => 'Calle 123',
        'zonaHoraria' => 'America/Lima', 'visible' => '0',
    ];
    comprobarStartup($request(['id' => '1'], $editarConfig)['status'] === 404
        && $request(['id' => '1'], $editarConfig, post: $cambiosConfig)['status'] === 404
        && $pdo->query('SELECT nombreLocal FROM locales WHERE idLocal = 1')->fetchColumn() === 'Local de prueba',
        'La configuración permite consultar o actualizar un local ajeno.');
    comprobarStartup($request($idConfig, $editarConfig, post: array_replace($cambiosConfig, ['csrf' => '']))['status'] === 403
        && $request($idConfig, $editarConfig, post: array_replace($cambiosConfig, ['zonaHoraria' => 'No/Existe']))['status'] === 422
        && $pdo->query('SELECT nombreLocal FROM locales WHERE idLocal = 3')->fetchColumn() === 'Local del anfitrion',
        'El formulario guarda cambios sin un CSRF o una zona horaria válidos.');
    $guardadoConfig = $request($idConfig, $editarConfig, post: $cambiosConfig);
    $editadoConfig = $request($idConfig, $editarConfig);
    $lista = $request(['embed' => '1'], $listaConfig);
    $leerLocalesMenu = static function (array $respuesta): ?array {
        return preg_match("/tipo: 'locales-opendoors-actualizados',\\s*locales: (\\[[^\\r\\n]*\\])/", $respuesta['body'], $datos)
            ? json_decode($datos[1], true) : null;
    };
    comprobarStartup($guardadoConfig['status'] === 303
        && $guardadoConfig['location'] === 'locales.php?embed=1'
        && $lista['status'] === 200
        && str_contains($lista['body'], '<p class="aviso" role="status">Cambios guardados.</p>')
        && !str_contains($request(['embed' => '1'], $listaConfig)['body'], 'Cambios guardados.')
        && str_contains($lista['body'], 'class="tarjeta no-visible" href="configuracionLocal.php?id=3&amp;embed=1"')
        && str_contains($lista['body'], '<h2>Casa &amp; Mar</h2>')
        && str_contains($lista['body'], '<dt>Dirección</dt><dd>Calle 123</dd>')
        && str_contains($lista['body'], '<dt>Zona horaria</dt><dd>America/Lima</dd>')
        && str_contains($lista['body'], '<dt>Visible en OpenDoors</dt><dd>No</dd>')
        && str_contains($editadoConfig['body'], '<option value="0" selected>No</option>'),
        'El guardado no vuelve al listado embebido o no refleja los cambios con una confirmación única.');
    $panelLocales = $request(['seccion' => 'empresa-3/puertas-prueba/configuracion/locales'], $panel);
    comprobarStartup($leerLocalesMenu($lista) === [['id' => 4, 'nombre' => 'Local <especial>']]
        && str_contains($panelLocales['body'], 'data-lista-modulo="empresa-3/puertas-prueba/locales"')
        && !str_contains($panelLocales['body'], 'seccion=empresa-3/puertas-prueba/locales/local-3'),
        'El local no visible no debe aparecer en el menú lateral ni en su actualización embebida.');
    $idAccesoLocalNoVisible = (int) $pdo->query("SELECT idAcceso FROM accesos WHERE token = 'LocalNoVisible'")->fetchColumn();
    $fichaAccesoNoVisible = $request(['id' => (string) $idAccesoLocalNoVisible],
        'ModoOrquestista/OpenDoors/Accesos/vetanaDelAcceso');
    comprobarStartup($request([], 'ApiSystem/ordenDeApertura_porLinkAcceso', post: ['token' => 'LocalNoVisible'])['status'] === 404
        && str_contains($fichaAccesoNoVisible['body'], 'Acceso no encontrado'),
        'Un acceso asociado a un local no visible no debe poder usarse ni administrarse desde OpenDoors.');
    $pdo->exec("DELETE FROM accesos WHERE token = 'LocalNoVisible'");
    comprobarStartup(preg_match('~data-lista-id="opendoors-lugares-3" data-lista-icono="([^"]+)"~', $panelLocales['body'], $iconoLista) === 1
        && preg_match('~href="\\?seccion=empresa-3/puertas-prueba/locales/local-4"[^>]*><svg class="ico"[^>]*><path d="([^"]+)"/></svg><span class="label">Local &lt;especial&gt;</span>~',
            $panelLocales['body'], $iconoLocal) === 1
        && $iconoLista[1] === $iconoLocal[1],
        'Los locales y la actualización dinámica deben usar el mismo icono de ubicación.');
    $restauradoConfig = $request(['id' => '3'], $editarConfig, post: [
        'csrf' => $csrf($editadoConfig), 'nombreLocal' => 'Local del anfitrion',
        'direccionLocal' => 'Direccion del anfitrion', 'zonaHoraria' => 'America/Guayaquil', 'visible' => '1',
    ]);
    comprobarStartup($restauradoConfig['status'] === 303
        && $restauradoConfig['location'] === 'locales.php'
        && (int) $pdo->query('SELECT visible FROM locales WHERE idLocal = 3')->fetchColumn() === 1,
        'No permite volver a mostrar el local o no vuelve al listado independiente.');
    comprobarStartup($leerLocalesMenu($request(['embed' => '1'], $listaConfig)) === [
        ['id' => 4, 'nombre' => 'Local <especial>'], ['id' => 3, 'nombre' => 'Local del anfitrion'],
    ], 'El local restaurado debe volver a incluirse en la actualización del menú lateral.');
    $response = $request(['seccion' => 'empresa-3/gestalo/configuracion/locales'], $panel);
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], '<h2>Empresa actualizada › GESTALO › Configuración › Lugares</h2>')
        && str_contains($response['body'], 'href="?seccion=empresa-3/gestalo/configuracion/locales" style="--d:3" class="active"'),
        'El enlace Locales de GESTALO abre su propia sección dentro del módulo.');
    $response = $request([], $panel);
    $posOpenDoors = strpos($response['body'], '<span class="label">Puertas &amp; &lt;Prueba&gt;</span>');
    $posGestalo = strpos($response['body'], '<span class="label">GESTALO</span>');
    comprobarStartup($posOpenDoors !== false && $posGestalo !== false && $posOpenDoors < $posGestalo
        && str_contains($response['body'], '<span class="label">Dashboard</span>')
        && str_contains($response['body'], '<span class="label">Listar (y editar)</span>')
        && str_contains($response['body'], '<span class="label">Habilitar/Deshabilitar</span>')
        && str_contains($response['body'], '<span class="label">Local del anfitrion</span>'),
        'No muestra OpenDoors con sus opciones antes de los demas modulos.');
    foreach (['crear' => 'Crear', 'listar' => 'Listar \\(y editar\\)',
        'revocar' => 'Habilitar/Deshabilitar', 'eliminar' => 'Eliminar'] as $clave => $etiqueta) {
        comprobarStartup(preg_match('~<a href="\\?seccion=empresa-3/puertas-prueba/accesos/' . $clave
            . '"[^>]*><svg class="ico"[^>]*><path d="[^"]+"/></svg><span class="label">'
            . $etiqueta . '</span></a>~', $response['body']) === 1,
            'Cada opción de Accesos debe mostrar su icono junto al texto.');
    }
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/accesos/revocar'], $panel);
    comprobarStartup(str_contains($response['body'], '<strong>Empresa actualizada › Puertas &amp; &lt;Prueba&gt; › Accesos › Habilitar/Deshabilitar</strong>')
        && str_contains($response['body'], 'OpenDoors/Accesos/busquedaAccesoRevocar?empresa=3&amp;embed=1'),
        'El menu de habilitacion no conserva la ruta de la seccion.');
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/accesos/listar'], $panel);
    comprobarStartup(str_contains($response['body'], 'OpenDoors/Accesos/listarAccesos?empresa=3&amp;embed=1'),
        'El menu de listado no conserva la ruta de la seccion.');
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/dashboard'], $panel);
    comprobarStartup(str_contains($response['body'], '<strong>Empresa actualizada › Puertas &amp; &lt;Prueba&gt; › Dashboard</strong>')
        && str_contains($response['body'], 'OpenDoors/Dashboard/resumen?empresa=3&amp;embed=1'),
        'La seccion de OpenDoors asignada no carga su pagina.');
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/locales/local-4'], $panel);
    comprobarStartup(str_contains($response['body'], '<strong>Empresa actualizada › Puertas &amp; &lt;Prueba&gt; › Lugares › Local &lt;especial&gt;</strong>'),
        'El título no muestra la ruta del lugar seleccionado de forma segura.');
    $response = $request(['seccion' => 'soporte/contacto'], $panel);
    comprobarStartup(str_contains($response['body'], '<strong>Soporte › Contacto</strong>'),
        'El título no identifica la sección de soporte.');
    $restaurarInfo = 'ModoOrquestista/Configuracion/OpenDoors/RestaurarInformacion.php';
    $embedInfo = ['embed' => '1'];
    $response = $request(['seccion' => 'empresa-3/puertas-prueba/configuracion/restaurar-informacion'], $panel);
    comprobarStartup(str_contains($response['body'], 'src="Configuracion/OpenDoors/RestaurarInformacion.php?empresa=3&amp;embed=1"'),
        'Configuración de OpenDoors no abre Restaurar información.');
    $pdo->exec("INSERT INTO locales (idLocal, idEmpresa, nombreLocal, direccionLocal, visible)
        VALUES (5, 3, 'Local no visible de prueba', 'Direccion', 0)");
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador IN (101, 102, 103)');
    $pdo->exec("INSERT INTO microcontroladores VALUES
        (201, 3, 3, NULL, '2020-01-01 00:00:00', 1, 7, 3),
        (202, 4, 3, NULL, '2020-01-01 00:00:00', 1, 8, 4),
        (203, 5, 3, NULL, '2020-01-01 00:00:00', 1, 9, 5),
        (204, 1, 1, NULL, '2020-01-01 00:00:00', 1, 10, 6)");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta, ejecutado) VALUES
        ('RestVencido', 3, 3, '2000-01-01 00:00:00', '2000-02-01 00:00:00', 0),
        ('RestUsado', 4, 3, '2000-01-01 00:00:00', '2099-12-31 00:00:00', 1),
        ('RestVigente', 3, 3, '2000-01-01 00:00:00', '2099-12-31 00:00:00', 0),
        ('RestFuturo', 4, 3, '2099-01-01 00:00:00', '2099-12-31 00:00:00', 0),
        ('RestEliminado', 5, 3, '2000-01-01 00:00:00', '2000-02-01 00:00:00', 0),
        ('RestAjeno', 1, 1, '2000-01-01 00:00:00', '2000-02-01 00:00:00', 0)");
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta, ejecutado, habilitado)
        VALUES ('RestDeshabilitado', 3, 3, '2000-01-01 00:00:00', '2000-02-01 00:00:00', 0, 0)");
    $formInfo = $request($embedInfo, $restaurarInfo);
    comprobarStartup($formInfo['status'] === 200
        && str_contains($formInfo['body'], '<option value="todos" selected>Todos los lugares visibles en OpenDoors</option>')
        && !str_contains($formInfo['body'], 'Selecciona un local o todos')
        && str_contains($formInfo['body'], '<option value="3">Local del anfitrion</option>')
        && str_contains($formInfo['body'], '<label for="seleccionarTodos"><strong>Seleccionar todos los datos</strong></label>')
        && str_contains($formInfo['body'], 'Se deshabilitarán los accesos vencidos o ya usados.</p>')
        && !str_contains($formInfo['body'], 'Local no visible de prueba') && !str_contains($formInfo['body'], 'Local de prueba'),
        'Restaurar información no selecciona todos por defecto o muestra opciones de locales incorrectas.');
    $postInfo = ['csrf' => $csrf($formInfo), 'alcance' => '3', 'campos' => ['cantidadAperturasExitosas']];
    foreach ([['alcance' => '5'], ['alcance' => '1'], ['campos' => []], ['campos' => ['cantidadAperturasExitosas', 'ultimaConsulta']]] as $invalido) {
        comprobarStartup($request($embedInfo, $restaurarInfo, post: array_replace($postInfo, $invalido))['status'] === 422,
            'Restaurar información aceptó un local o un campo inválido.');
    }
    comprobarStartup($request($embedInfo, $restaurarInfo, post: array_replace($postInfo, ['csrf' => '']))['status'] === 403
        && (int) $pdo->query('SELECT cantidadAperturasExitosas FROM microcontroladores WHERE idMicrocontrolador = 201')->fetchColumn() === 7,
        'Una restauración inválida o sin CSRF modificó datos.');
    $contadoresInfo = fn(PDO $db) => array_map('intval', $db->query(
        'SELECT idMicrocontrolador, cantidadAperturasExitosas FROM microcontroladores
         WHERE idMicrocontrolador BETWEEN 201 AND 204 ORDER BY idMicrocontrolador'
    )->fetchAll(PDO::FETCH_KEY_PAIR));
    $response = $request($embedInfo, $restaurarInfo, post: $postInfo);
    comprobarStartup($response['status'] === 303 && $response['location'] === 'RestaurarInformacion.php?embed=1'
        && $contadoresInfo($pdo) === [201 => 0, 202 => 8, 203 => 9, 204 => 10]
        && (int) $pdo->query('SELECT cantidadAperturasFallidas FROM microcontroladores WHERE idMicrocontrolador = 201')->fetchColumn() === 3
        && $pdo->query('SELECT ultimaApertura FROM microcontroladores WHERE idMicrocontrolador = 201')->fetchColumn() === '2020-01-01 00:00:00'
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE token = 'RestVencido'")->fetchColumn() === 0,
        'La restauración individual alteró un local o campo no seleccionado.');
    $response = $request($embedInfo, $restaurarInfo, post: array_replace($postInfo, ['campos' => ['accesosInservibles']]));
    comprobarStartup($response['status'] === 303
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE token = 'RestVencido'")->fetchColumn() === 1
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE token = 'RestDeshabilitado'")->fetchColumn() === 1
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE token = 'RestUsado'")->fetchColumn() === 0
        && (int) $pdo->query("SELECT habilitado FROM accesos WHERE token = 'RestVencido'")->fetchColumn() === 1,
        'La restauración de accesos no respeta el local o modifica el estado habilitado.');
    $pdo->exec("UPDATE accesos SET eliminado = 0 WHERE token IN ('RestVencido', 'RestDeshabilitado')");
    $desdeInfo = gmdate('Y-m-d H:i:s');
    $response = $request($embedInfo, $restaurarInfo, post: array_replace($postInfo, [
        'alcance' => 'todos', 'campos' => ['ultimaApertura', 'cantidadAperturasExitosas', 'cantidadAperturasFallidas', 'accesosInservibles'],
    ]));
    $hastaInfo = gmdate('Y-m-d H:i:s');
    $aperturasInfo = $pdo->query('SELECT idMicrocontrolador, ultimaApertura FROM microcontroladores
        WHERE idMicrocontrolador BETWEEN 201 AND 204')->fetchAll(PDO::FETCH_KEY_PAIR);
    $accesosInfo = array_map('intval', $pdo->query("SELECT token, eliminado FROM accesos WHERE token LIKE 'Rest%'")->fetchAll(PDO::FETCH_KEY_PAIR));
    comprobarStartup($response['status'] === 303
        && str_contains($request($embedInfo, $restaurarInfo)['body'], 'Información restaurada.')
        && $contadoresInfo($pdo) === [201 => 0, 202 => 0, 203 => 9, 204 => 10]
        && array_map('intval', $pdo->query('SELECT cantidadAperturasFallidas FROM microcontroladores
            WHERE idMicrocontrolador BETWEEN 201 AND 204 ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_COLUMN)) === [0, 0, 5, 6]
        && $aperturasInfo[201] >= $desdeInfo && $aperturasInfo[201] <= $hastaInfo
        && $aperturasInfo[202] === $aperturasInfo[201]
        && $aperturasInfo[203] === '2020-01-01 00:00:00' && $aperturasInfo[204] === '2020-01-01 00:00:00'
        && $accesosInfo == ['RestVencido' => 1, 'RestUsado' => 1, 'RestDeshabilitado' => 1, 'RestVigente' => 0,
            'RestFuturo' => 0, 'RestEliminado' => 0, 'RestAjeno' => 0],
        'Restaurar todos no respetó la hora UTC, la vigencia de accesos o el alcance por empresa y local.');
    comprobarStartup((int) $pdo->query("SELECT COUNT(*) FROM accesos WHERE token LIKE 'Rest%' AND habilitado = 0")->fetchColumn() === 1,
        'Restaurar accesos no debe modificar su estado habilitado.');
    $idsRestaurados = $pdo->query("SELECT token, idAcceso FROM accesos
        WHERE token IN ('RestVencido', 'RestUsado', 'RestVigente')")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['listarAccesos', 'busquedaAccesoRevocar'] as $vistaAcceso) {
        $listadoRestaurado = $request([], 'ModoOrquestista/OpenDoors/Accesos/' . $vistaAcceso);
        foreach (['RestVencido', 'RestUsado', 'RestVigente'] as $tokenRestaurado) {
            $enLista = preg_match('~<tr\b[^>]*>\s*<td>(?:<a\b[^>]*>)?' . (int) $idsRestaurados[$tokenRestaurado]
                . '(?:</a>)?</td>~s', $listadoRestaurado['body']) === 1;
            comprobarStartup($enLista === ($tokenRestaurado === 'RestVigente'),
                'La restauración no refleja la visibilidad de ' . $tokenRestaurado . ' en ' . $vistaAcceso . '.');
        }
    }
    $pdo->exec("DELETE FROM accesos WHERE token LIKE 'Rest%'");
    $localApertura = 'ModoOrquestista/OpenDoors/Locales/localSeleccionado';
    $idEstadoAnfitrion = str_repeat('c', 64);
    publicarEstadoTemporal(3, 3, $idEstadoAnfitrion, 'pendiente', 1, 12);
    touch($marcaConexion);
    $estadoAnfitrion = $request(['id' => '3', 'solicitud' => $idEstadoAnfitrion, 'estado' => '1'],
        'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup($estadoAnfitrion['status'] === 200
        && (json_decode($estadoAnfitrion['body'], true)['estado'] ?? '') === 'pendiente',
        'El anfitrion no lee el estado temporal sin conectar a OpenDoors.');
    unlink($marcaConexion);
    $estadoOtroLocal = $request(['id' => '4', 'solicitud' => $idEstadoAnfitrion, 'estado' => '1'],
        'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($estadoOtroLocal['body'], true)['estado'] ?? '') === 'sin_solicitud',
        'Un estado temporal se pudo consultar desde otro local.');
    invalidarEstadoTemporal($idEstadoAnfitrion);
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now', '-16 seconds') WHERE idMicrocontrolador = 201");
    $formApertura = $request(['id' => '3'], $localApertura);
    $postApertura = ['csrf' => $csrf($formApertura), 'accion' => 'abrir_puerta'];
    comprobarStartup(str_contains($formApertura['body'], '<p class="aviso error" id="estadoError" role="status" data-color-estado><span class="estado-icono" aria-hidden="true"></span><span data-mensaje-estado>El dispositivo de apertura está inactivo.')
        && preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $formApertura['body']) === 1,
        'Una consulta de hace 16 segundos debe deshabilitar la apertura.');
    $estadoLocal = $request(['id' => '3'], $localApertura, post: ['accion' => 'estado_dispositivo']);
    $datosEstadoLocal = json_decode($estadoLocal['body'], true);
    comprobarStartup(($datosEstadoLocal['valido'] ?? true) === false
        && ($datosEstadoLocal['mensaje'] ?? '') === 'El dispositivo de apertura está inactivo. Verifica que esté conectado.',
        'La consulta de estado del local debe detectar el dispositivo inactivo.');
    $response = $request(['id' => '3'], $localApertura, post: $postApertura);
    comprobarStartup($response['status'] === 409
        && (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 3')->fetchColumn() === 0,
        'Un POST directo no debe abrir con dispositivo inactivo.');
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now', '+5 seconds') WHERE idMicrocontrolador = 201");
    comprobarStartup(str_contains($request(['id' => '3'], $localApertura)['body'], 'dispositivo de apertura está inactivo'),
        'Una fecha futura no debe considerarse actividad.');
    comprobarStartup(dispositivoActivo(15) && !dispositivoActivo(16) && !dispositivoActivo(-1)
        && !dispositivoActivo(null), 'El limite de actividad debe ser de 0 a 15 segundos.');
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now') WHERE idMicrocontrolador = 201");
    $estadoLocal = $request(['id' => '3'], $localApertura, post: ['accion' => 'estado_dispositivo']);
    $datosEstadoLocal = json_decode($estadoLocal['body'], true);
    comprobarStartup(($datosEstadoLocal['valido'] ?? false) === true
        && ($datosEstadoLocal['mensaje'] ?? '') === 'El dispositivo de apertura está activo.',
        'La consulta de estado del local debe detectar el dispositivo activo.');
    touch($marcaFallo);
    $falloSeguimiento = $request(['id' => '3'], $localApertura, post: $postApertura);
    comprobarStartup(str_contains($falloSeguimiento['body'], 'No se pudo completar la operación')
        && (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 3')->fetchColumn() === 0,
        'Un fallo al iniciar el seguimiento debe revertir la apertura manual.');
    unlink($marcaFallo);
    $formApertura = $request(['id' => '3'], $localApertura);
    comprobarStartup(preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $formApertura['body']) === 0
        && str_contains($formApertura['body'], '<p class="aviso" id="estadoError" role="status" data-color-estado><span class="estado-icono" aria-hidden="true"></span><span data-mensaje-estado>El dispositivo de apertura está activo.</span></p>'),
        'Un dispositivo activo debe habilitar la apertura y mostrar su estado.');
    comprobarStartup(str_contains($formApertura['body'], '<div class="confirmacion-apertura" id="confirmacionApertura" hidden>')
        && str_contains($formApertura['body'], '<iframe id="confirmacionAperturaFrame" name="confirmacionAperturaFrame"'),
        'La ficha del local debe disponer del iframe oculto para la confirmacion de apertura.');
    $vistaConfirmacion = $request(['id' => '3', 'embed' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup(str_contains($vistaConfirmacion['body'], 'id="cerrarDialogo" hidden>Cerrar diálogo</button>')
        && !str_contains($vistaConfirmacion['body'], 'Volver al local'),
        'La confirmacion embebida debe ofrecer Cerrar dialogo en lugar de Volver al local.');
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now', '-16 seconds') WHERE idMicrocontrolador = 201");
    $response = $request(['id' => '3'], $localApertura, post: $postApertura);
    comprobarStartup($response['status'] === 409 && str_contains($response['body'], 'dispositivo de apertura está inactivo')
        && (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 3')->fetchColumn() === 0,
        'Debe volver a validar la actividad al enviar una pagina cargada como activa.');
    $pdo->exec("UPDATE microcontroladores SET ultimaConsulta = datetime('now'), habilitado = 0 WHERE idMicrocontrolador = 201");
    $response = $request(['id' => '3'], $localApertura, post: $postApertura);
    comprobarStartup($response['status'] === 409 && str_contains($response['body'], 'dispositivo de apertura está deshabilitado'),
        'Un dispositivo activo pero deshabilitado no debe permitir abrir.');
    $pdo->exec("UPDATE microcontroladores SET habilitado = 1 WHERE idMicrocontrolador = 201");
    $pdo->exec("INSERT INTO microcontroladores (idMicrocontrolador, idLocal, idEmpresa, ultimaConsulta, habilitado)
        VALUES (205, 3, 3, datetime('now'), 1)");
    $response = $request(['id' => '3'], $localApertura, post: $postApertura);
    comprobarStartup($response['status'] === 409 && str_contains($response['body'], 'más de un dispositivo asociado'),
        'Los dispositivos duplicados deben bloquear la apertura.');
    $response = $request(['id' => '3'], $localApertura);
    comprobarStartup(str_contains($response['body'], 'más de un dispositivo asociado')
        && preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $response['body']) === 1,
        'La pagina no advierte ni bloquea los dispositivos duplicados.');
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador = 205');
    $response = $request(['id' => '4'], $localApertura);
    comprobarStartup(str_contains($response['body'], 'dispositivo de apertura está inactivo'),
        'El estado del dispositivo debe corresponder al lugar seleccionado.');
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador = 202');
    $response = $request(['id' => '4'], $localApertura);
    comprobarStartup(str_contains($response['body'], 'no tiene un dispositivo de apertura asociado')
        && preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $response['body']) === 1,
        'Un lugar sin dispositivo no debe permitir abrir.');
    comprobarStartup($request(['id' => '4'], $localApertura, post: $postApertura)['status'] === 409
        && (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 4')->fetchColumn() === 0,
        'Un POST directo no debe abrir un lugar sin dispositivo.');
    $pdo->exec("INSERT INTO microcontroladores VALUES
        (202, 4, 3, NULL, '2020-01-01 00:00:00', 1, 0, 0)");
    $pdo->exec('UPDATE locales SET habilitado = 0 WHERE idLocal = 3');
    $response = $request(['id' => '3'], $localApertura);
    comprobarStartup(str_contains($response['body'], 'El lugar está deshabilitado.')
        && preg_match('~<button[^>]*disabled[^>]*>Abrir puerta</button>~', $response['body']) === 1,
        'Un lugar deshabilitado no debe permitir abrir aunque el dispositivo este activo.');
    $pdo->exec('UPDATE locales SET habilitado = 1 WHERE idLocal = 3');
    $antesCancelar = $pdo->query('SELECT cantidadAperturasExitosas, cantidadAperturasFallidas, ultimaApertura
        FROM microcontroladores WHERE idLocal = 3 ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC);
    $response = $request(['id' => '3'], $localApertura, post: $postApertura);
    comprobarStartup($response['status'] === 302, 'No emite la apertura manual con seguimiento.');
    $solicitudCancelada = [];
    parse_str((string) parse_url($response['location'], PHP_URL_QUERY), $solicitudCancelada);
    $formPendiente = $request(['id' => '3'], $localApertura);
    comprobarStartup(str_contains($formPendiente['body'], '<dd id="estadoAccionar" data-estado-apertura="pendiente">Activado (puerta solicitada)</dd>')
        && preg_match('~<button[^>]*id="btnAbrir"[^>]*disabled[^>]*>Abrir puerta</button>~', $formPendiente['body']) === 1
        && preg_match('~<button[^>]*id="btnAnular"[^>]*>Anular apertura de puerta</button>~', $formPendiente['body']) === 1,
        'La ficha debe reflejar la apertura pendiente y permitir anularla.');
    comprobarStartup($request(['id' => '3'], $localApertura, post: $postApertura)['status'] === 409,
        'Una segunda apertura pisa el seguimiento de una solicitud pendiente.');
    $response = $request(['id' => '3'], $localApertura,
        post: array_replace($postApertura, ['accion' => 'anular_apertura']),
        additionalHeaders: ['X-Requested-With: XMLHttpRequest']);
    $datosAnulacion = json_decode($response['body'], true);
    comprobarStartup($response['status'] === 200
        && ($datosAnulacion['ok'] ?? false) === true
        && ($datosAnulacion['estado'] ?? '') === 'cancelada'
        && ($datosAnulacion['aperturaPendiente'] ?? true) === false
        && str_contains($response['body'], 'fue anulada')
        && $pdo->query('SELECT cantidadAperturasExitosas, cantidadAperturasFallidas, ultimaApertura
            FROM microcontroladores WHERE idLocal = 3 ORDER BY idMicrocontrolador')->fetchAll(PDO::FETCH_ASSOC) === $antesCancelar,
        'La anulacion AJAX modifica los contadores o ultima apertura.');
    $response = $request($solicitudCancelada + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'cancelada',
        'La pantalla confunde una anulacion manual con una apertura exitosa.');
    $request(['id' => '3'], $localApertura, post: $postApertura);
    $response = $request($solicitudCancelada + ['estado' => '1'], 'ModoOrquestista/OpenDoors/puertaAccionada');
    comprobarStartup((json_decode($response['body'], true)['estado'] ?? '') === 'sin_solicitud'
        && $pdo->query('SELECT aperturaEstado FROM locales WHERE idLocal = 3')->fetchColumn() === 'pendiente',
        'Una pantalla antigua consulta o elimina la solicitud nueva.');
    $request(['id' => '3'], $localApertura,
        post: array_replace($postApertura, ['accion' => 'anular_apertura']));
    $pdo->exec('DELETE FROM microcontroladores WHERE idMicrocontrolador BETWEEN 201 AND 204');
    $pdo->exec('DELETE FROM locales WHERE idLocal = 5');
    $pdo->exec('DELETE FROM empresas_modulos WHERE idEmpresa = 3 AND idModulo IN (1, 2)');
    comprobarStartup($request($embedInfo, $restaurarInfo, post: $postInfo)['status'] === 403,
        'Restaurar información acepta cambios sin OpenDoors habilitado.');
    $response = $request(['seccion' => 'empresa-3/modulo-2'], $panel);
    comprobarStartup(!str_contains($response['body'], '<span class="label">GESTALO</span>')
        && !str_contains($response['body'], '<span class="label">Puertas &amp; &lt;Prueba&gt;</span>')
        && !str_contains($response['body'], '<h2>GESTALO</h2>')
        && str_contains($response['body'], '<span class="label">Otro &amp; &lt;modulo&gt;</span>'),
        'La revocacion de modulos no se refleja inmediatamente.');
    $pdo->exec('DROP TABLE empresas_modulos');
    $response = $request([], $panel);
    comprobarStartup($response['status'] === 503
        && str_contains($response['body'], 'No se pudieron cargar los módulos.'),
        'Un error al consultar los modulos no debe ocultarse como una lista vacia.');

    $pdo->exec('CREATE TABLE empresas_modulos (idEmpresa INTEGER, idModulo INTEGER, habilitado INTEGER NOT NULL,
        licenciaExpira TEXT NOT NULL DEFAULT "2099-12-31 00:00:00", PRIMARY KEY (idEmpresa, idModulo))');
    $pdo->exec('INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado) VALUES (3, 1, 1)');
    $pdo->exec("UPDATE locales SET zonaHoraria = 'Asia/Tokyo' WHERE idLocal = 3 AND idEmpresa = 3");
    $fichaLocal = 'ModoOrquestista/OpenDoors/Locales/localSeleccionado';
    $localConZona = $request(['id' => '3'], $fichaLocal);
    comprobarStartup($localConZona['status'] === 200
        && str_contains($localConZona['body'], '<dt>Zona horaria</dt><dd>Asia/Tokyo | UTC +09:00</dd>')
        && !str_contains($localConZona['body'], 'name="zona_horaria"'),
        'La ficha debe mostrar la zona horaria sin permitir editarla.');
    $respuesta = $request(['id' => '3'], $fichaLocal, post: [
        'accion' => 'guardar_zona', 'csrf' => $csrf($localConZona), 'zona_horaria' => 'America/Lima',
    ]);
    comprobarStartup($respuesta['status'] === 400
        && $pdo->query('SELECT zonaHoraria FROM locales WHERE idLocal = 3 AND idEmpresa = 3')->fetchColumn() === 'Asia/Tokyo',
        'La ficha no debe permitir modificar la zona horaria mediante POST.');
    $crearAcceso = 'ModoOrquestista/OpenDoors/Accesos/CrearAccesoLocal';
    $pdo->exec("INSERT OR REPLACE INTO soporte (idSoporte, telefonoContacto) VALUES (1, '+51987654321')");
    $pdo->exec("UPDATE locales SET latitud = '-12.1234567', longitud = NULL WHERE idLocal = 3");
    $response = $request(['id' => '3'], $crearAcceso);
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], 'name="acepta_sin_ubicacion" value="1"')
        && str_contains($response['body'], '<dt>Latitud</dt><dd>-12.1234567</dd>')
        && !str_contains($response['body'], '<dt>Longitud</dt>')
        && str_contains($response['body'], 'required')
        && str_contains($response['body'], 'href="https://wa.me/51987654321?text=')
        && str_contains($response['body'], 'desde cualquier ubicación'),
        'Un local sin longitud debe exigir consentimiento, mostrar solo la latitud e incluir el enlace de soporte.');
    $pdo->exec("UPDATE locales SET latitud = NULL, longitud = '-77.1234567' WHERE idLocal = 3");
    $soloLatitudNula = $request(['id' => '3'], $crearAcceso);
    comprobarStartup(str_contains($soloLatitudNula['body'], 'name="acepta_sin_ubicacion" value="1"')
        && !str_contains($soloLatitudNula['body'], '<dt>Latitud</dt>')
        && str_contains($soloLatitudNula['body'], '<dt>Longitud</dt><dd>-77.1234567</dd>'),
        'Un local sin latitud debe exigir consentimiento y mostrar solo la longitud.');
    $pdo->exec("UPDATE locales SET latitud = '-12.1234567', longitud = '-77.1234567' WHERE idLocal = 3");
    $coordenadasCompletas = $request(['id' => '3'], $crearAcceso);
    comprobarStartup(!str_contains($coordenadasCompletas['body'], 'name="acepta_sin_ubicacion"')
        && str_contains($coordenadasCompletas['body'], '<dt>Latitud</dt><dd>-12.1234567</dd>')
        && str_contains($coordenadasCompletas['body'], '<dt>Longitud</dt><dd>-77.1234567</dd>'),
        'Debe mostrar ambas coordenadas sin exigir consentimiento cuando están definidas.');
    $pdo->exec("UPDATE locales SET latitud = NULL, longitud = '-77.1234567' WHERE idLocal = 3");
    $accesosAntesSinConsentimiento = (int) $pdo->query('SELECT COUNT(*) FROM accesos WHERE idEmpresa = 3')->fetchColumn();
    $sinConsentimiento = $request(['id' => '3'], $crearAcceso, post: [
        'csrf' => $csrf($soloLatitudNula),
        'activo_desde' => '2000-01-02T03:04',
        'activo_hasta' => '2099-01-02T03:04',
    ]);
    comprobarStartup(str_contains($sinConsentimiento['body'], 'Debes aceptar que el acceso permitirá abrir')
        && (int) $pdo->query('SELECT COUNT(*) FROM accesos WHERE idEmpresa = 3')->fetchColumn() === $accesosAntesSinConsentimiento,
        'No debe crear un acceso sin el consentimiento requerido cuando faltan coordenadas.');
    $response = $request(['id' => '3'], $crearAcceso, post: [
        'csrf' => $csrf($soloLatitudNula),
        'activo_desde' => '2000-01-02T03:04',
        'activo_hasta' => '2099-01-02T03:04',
        'acepta_sin_ubicacion' => '1',
    ]);
    $nuevoAcceso = $pdo->query('SELECT idAcceso, token, activoDesde, activoHasta FROM accesos WHERE idEmpresa = 3')->fetch(PDO::FETCH_ASSOC);
    comprobarStartup($response['status'] === 200 && $nuevoAcceso !== false,
        'No crea el acceso de prueba.');
    comprobarStartup($nuevoAcceso['activoDesde'] === '2000-01-01 18:04:00'
        && $nuevoAcceso['activoHasta'] === '2099-01-01 18:04:00', 'No guarda el horario de Tokio convertido a UTC.');
    $respuesta = $request(['token' => $nuevoAcceso['token']], 'accesoPuerta');
    comprobarStartup(str_contains($respuesta['body'], '02/01/2000 03:04')
        && str_contains($respuesta['body'], 'Asia/Tokyo'), 'El huésped no ve la hora y zona del alojamiento.');
    $enlaceEsperado = 'https://puertas.example.test/instalacion/entrada?token=' . $nuevoAcceso['token'];
    comprobarStartup(str_contains($response['body'], $enlaceEsperado)
        && str_contains($response['body'], rawurlencode($enlaceEsperado)),
        'El enlace creado o compartido por WhatsApp no usa la configuracion central.');
    comprobarStartup(!str_contains($response['body'], '>' . $nuevoAcceso['token'] . '</div>')
        && str_contains($response['body'], 'id="btnCopiar"')
        && str_contains($response['body'], 'id="linkAcceso">' . $enlaceEsperado . '</div>'),
        'La confirmacion muestra el token separado o no permite copiar el enlace.');
    $pdo->exec('DELETE FROM soporte');
    $listado = $request([], 'ModoOrquestista/OpenDoors/Accesos/listarAccesos');
    $instruccion = strpos($listado['body'], 'Seleccione un acceso para editarlo');
    $tabla = strpos($listado['body'], '<table>');
    comprobarStartup($instruccion !== false && $tabla !== false && $instruccion < $tabla
        && str_contains($listado['body'], 'vetanaDelAcceso?id=' . $nuevoAcceso['idAcceso']),
        'El listado no indica como editar un acceso antes de la tabla.');
    comprobarStartup(str_contains($listado['body'], 'data-desde="2000-01-02"') &&
        str_contains($listado['body'], 'data-hasta="2099-01-02"'), 'El filtro no usa el día local.');
    foreach (['listarAccesos', 'busquedaAccesoRevocar'] as $vistaZona) {
        $listaZona = $request([], 'ModoOrquestista/OpenDoors/Accesos/' . $vistaZona);
        comprobarStartup(str_contains($listaZona['body'], '02/01/2000 03:04 | UTC +09:00'),
            'El listado debe mostrar el desfase UTC completo de cada fecha.');
    }
    $response = $request(['id' => (string) $nuevoAcceso['idAcceso']],
        'ModoOrquestista/OpenDoors/Accesos/vetanaDelAcceso.php');
    comprobarStartup($response['status'] === 200
        && str_contains($response['body'], $enlaceEsperado)
        && str_contains($response['body'], rawurlencode($enlaceEsperado))
        && str_contains($response['body'], 'id="btnCopiar"')
        && !str_contains($response['body'], '<dt>Token</dt>')
        && !str_contains($response['body'], '<dd>' . $nuevoAcceso['token'] . '</dd>'),
        'El detalle debe mantener el enlace compartible sin mostrar el token separado.');
    comprobarStartup(str_contains($response['body'], 'Deshabilitar acceso'),
        'El detalle no muestra la accion de deshabilitar.');
    comprobarStartup(str_contains($response['body'], 'value="2000-01-02T03:04:00"'),
        'El formulario de edición no muestra el horario del local.');
    $idAcceso = (int) $nuevoAcceso['idAcceso'];
    $editarAcceso = 'ModoOrquestista/OpenDoors/Accesos/vetanaDelAcceso';
    $response = $request(['id' => (string) $idAcceso], $editarAcceso, post: [
        'accion' => 'actualizar', 'csrf' => $csrf($response), 'id_local' => '3', 'habilitado' => '1',
        'activo_desde' => '2000-01-02T04:05:06', 'activo_hasta' => '2099-01-02T03:04',
    ]);
    comprobarStartup($response['status'] === 303 && str_starts_with($response['location'], 'listarAccesos')
        && $pdo->query("SELECT activoDesde FROM accesos WHERE idAcceso = $idAcceso")->fetchColumn() === '2000-01-01 19:05:06',
        'La edición no guarda la nueva hora local en UTC o no vuelve a la lista.');
    $filtrosEdicion = [
        'f_id' => (string) $idAcceso, 'f_desde' => '2000-01-01', 'f_hasta' => '2099-12-31',
        'f_local' => 'Local del anfitrion - Direccion del anfitrion', 'f_local_id' => '3',
        'f_empresa' => 'Dueno & <prueba>', 'f_ejecutado' => 'No', 'f_habilitado' => 'Sí', 'f_enrango' => 'No',
    ];
    $detalleFiltrado = $request(['id' => (string) $idAcceso, 'empresa' => '3', 'embed' => '1'] + $filtrosEdicion, $editarAcceso);
    comprobarStartup(str_contains($detalleFiltrado['body'], 'name="f_empresa" value="Dueno &amp; &lt;prueba&gt;"')
        && str_contains($detalleFiltrado['body'], 'name="f_local_id" value="3"')
        && str_contains($detalleFiltrado['body'], 'f_local_id=3'),
        'El detalle no conserva y escapa los filtros en el formulario y enlace de regreso.');
    $datosEdicion = [
        'id' => (string) $idAcceso, 'empresa' => '3', 'embed' => '1', 'accion' => 'actualizar',
        'csrf' => $csrf($detalleFiltrado), 'id_local' => '3', 'habilitado' => '1',
        'activo_desde' => '2000-01-02T04:05:06', 'activo_hasta' => '2099-01-02T03:04',
    ] + $filtrosEdicion;
    $invalida = $request([], $editarAcceso, post: array_replace($datosEdicion, ['activo_hasta' => '1999-01-01T00:00']));
    comprobarStartup($invalida['status'] === 200 && str_contains($invalida['body'], 'debe ser posterior')
        && str_contains($invalida['body'], 'name="f_local_id" value="3"'),
        'Un error de validación debe permanecer en edición y conservar filtros.');
    $actualizada = $request([], $editarAcceso, post: $datosEdicion);
    $parametrosRegreso = [];
    parse_str((string) parse_url($actualizada['location'], PHP_URL_QUERY), $parametrosRegreso);
    comprobarStartup($actualizada['status'] === 303 && str_starts_with($actualizada['location'], 'listarAccesos?')
        && ($parametrosRegreso['empresa'] ?? '') === '3' && ($parametrosRegreso['embed'] ?? '') === '1'
        && array_intersect_key($parametrosRegreso, $filtrosEdicion) === $filtrosEdicion,
        'La actualización debe redirigir conservando empresa, modo embebido y todos los filtros.');
    $toggle = $request([], $editarAcceso, post: array_replace($datosEdicion, ['accion' => 'toggle']));
    comprobarStartup($toggle['status'] === 200 && str_contains($toggle['body'], 'El acceso fue deshabilitado.')
        && str_contains($toggle['body'], 'name="f_local_id" value="3"'),
        'Deshabilitar debe permanecer en edición y conservar los filtros.');
    $toggle = $request([], $editarAcceso, post: array_replace($datosEdicion, ['accion' => 'toggle']));
    comprobarStartup($toggle['status'] === 200 && str_contains($toggle['body'], 'El acceso fue habilitado.'),
        'Habilitar debe permanecer en edición.');
    $pdo->exec("UPDATE locales SET zonaHoraria = 'America/Lima' WHERE idLocal = 3 AND idEmpresa = 3");
    $localConZona = $request(['id' => '3'], $fichaLocal);
    comprobarStartup(str_contains($localConZona['body'], '<dt>Zona horaria</dt><dd>America/Lima | UTC -05:00</dd>'),
        'La ficha no muestra el desfase UTC esperado para Lima.');
    $listaLima = $request([], 'ModoOrquestista/OpenDoors/Accesos/listarAccesos');
    comprobarStartup(str_contains($listaLima['body'], '01/01/2000 14:05 | UTC -05:00'),
        'El listado no muestra el desfase UTC completo de Lima.');
    $response = $request(['id' => (string) $idAcceso], $editarAcceso);
    comprobarStartup(str_contains($response['body'], 'value="2000-01-01T14:05:06"')
        && $pdo->query("SELECT activoDesde FROM accesos WHERE idAcceso = $idAcceso")->fetchColumn() === '2000-01-01 19:05:06',
        'Cambiar la zona debe cambiar lo mostrado sin mover la vigencia.');

    require_once dirname(__DIR__) . '/Modulos/OpenDoors/Nucleo/util/vigencia_accesos.php';
    $formatoZona = 'd/m/Y H:i | \U\T\C P';
    comprobarStartup(mostrarFechaAcceso('2026-01-01 12:00:00', 'America/New_York', $formatoZona) === '01/01/2026 07:00 | UTC -05:00'
        && mostrarFechaAcceso('2026-07-01 12:00:00', 'America/New_York', $formatoZona) === '01/07/2026 08:00 | UTC -04:00'
        && mostrarFechaAcceso('2026-01-01 12:00:00', 'Asia/Kathmandu', $formatoZona) === '01/01/2026 17:45 | UTC +05:45',
        'El desfase debe corresponder al instante y admitir cambios de horario y fracciones de hora.');
    comprobarStartup(fechaAccesoEnUtc('2026-03-08T02:30', 'America/New_York') === null
        && fechaAccesoEnUtc('2026-11-01T01:30', 'America/New_York') === null
        && fechaAccesoEnUtc('2026-11-01T02:30', 'America/New_York') === '2026-11-01 07:30:00',
        'La conversión no distingue horas omitidas, repetidas y válidas.');
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta, habilitado)
        VALUES ('TokenDeshabilitado', 3, 3, '2000-01-01 00:00:00', '2099-12-31 23:59:59', 0)");
    $idDeshabilitado = (int) $pdo->lastInsertId();
    $lista = 'ModoOrquestista/OpenDoors/Accesos/busquedaAccesoRevocar';
    $response = $request(['embed' => '1'], $lista);
    comprobarStartup(str_contains($response['body'], 'Habilitar/Deshabilitar accesos')
        && str_contains($response['body'], "revocarAcceso?id=$idAcceso&amp;origen=busqueda&amp;embed=1\">Deshabilitar</a>")
        && str_contains($response['body'], "revocarAcceso?id=$idDeshabilitado&amp;origen=busqueda&amp;embed=1\">Habilitar</a>"),
        'La lista no muestra las acciones correspondientes al estado del acceso.');
    $confirmar = 'ModoOrquestista/OpenDoors/Accesos/revocarAcceso';
    foreach ([[$idAcceso, 0, 'Deshabilitar'], [$idDeshabilitado, 1, 'Habilitar']] as [$id, $esperado, $accion]) {
        $response = $request(['id' => (string) $id, 'origen' => 'busqueda', 'embed' => '1'], $confirmar);
        comprobarStartup(str_contains($response['body'], "$accion acceso</button>"),
            'La confirmacion muestra una accion incorrecta.');
        $response = $request([], $confirmar, post: [
            'id' => (string) $id, 'origen' => 'busqueda', 'embed' => '1', 'csrf' => $csrf($response),
        ]);
        comprobarStartup($response['status'] === 302 && $response['location'] === 'busquedaAccesoRevocar?embed=1'
            && (int) $pdo->query("SELECT habilitado FROM accesos WHERE idAcceso = $id")->fetchColumn() === $esperado,
            'La accion no actualiza el estado o no vuelve a la lista.');
    }

    $seccionEliminar = $request(['seccion' => 'empresa-3/puertas-prueba/accesos/eliminar'], $panel);
    comprobarStartup(str_contains($seccionEliminar['body'], '<strong>Empresa actualizada › Puertas &amp; &lt;Prueba&gt; › Accesos › Eliminar</strong>')
        && str_contains($seccionEliminar['body'], 'OpenDoors/Accesos/busquedaAccesoRevocar?modo=eliminar&amp;empresa=3&amp;embed=1'),
        'El menú no abre la vista de eliminación de accesos.');
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('EliminarPrueba', 3, 3, '2000-01-01 00:00:00', '2099-12-31 23:59:59')");
    $idEliminar = (int) $pdo->lastInsertId();
    $listaEliminar = $request(['modo' => 'eliminar', 'empresa' => '3', 'embed' => '1'], $lista);
    comprobarStartup(str_contains($listaEliminar['body'], '<h1>Eliminar accesos</h1>')
        && str_contains($listaEliminar['body'], "revocarAcceso?id=$idEliminar&amp;modo=eliminar&amp;embed=1&amp;empresa=3\">Eliminar</a>")
        && str_contains($listaEliminar['body'], 'id="f-local"') && str_contains($listaEliminar['body'], 'id="f-enrango"')
        && !str_contains($listaEliminar['body'], '>Habilitar</a>') && !str_contains($listaEliminar['body'], '>Deshabilitar</a>'),
        'La vista Eliminar debe conservar los filtros y mostrar solo la acción Eliminar.');
    $cookiesEliminar = $cookies;
    $cookies = [];
    comprobarStartup($request(['modo' => 'eliminar'], $lista)['status'] === 302
        && $request(['modo' => 'eliminar', 'id' => (string) $idEliminar], $confirmar)['status'] === 302,
        'La lista y confirmación de eliminación deben requerir sesión.');
    $cookies = $cookiesEliminar;
    $confirmarEliminar = $request(['id' => (string) $idEliminar, 'modo' => 'eliminar', 'empresa' => '3', 'embed' => '1'], $confirmar);
    comprobarStartup(str_contains($confirmarEliminar['body'], '¿Deseas eliminar este acceso de la lista?')
        && str_contains($confirmarEliminar['body'], 'Su enlace seguirá funcionando')
        && str_contains($confirmarEliminar['body'], 'name="modo" value="eliminar"')
        && str_contains($confirmarEliminar['body'], '>Eliminar acceso</button>')
        && str_contains($confirmarEliminar['body'], 'busquedaAccesoRevocar?modo=eliminar&amp;embed=1&amp;empresa=3')
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE idAcceso = $idEliminar")->fetchColumn() === 0,
        'La confirmación debe explicar el efecto y no cambiar datos al abrirse.');
    $postEliminar = ['id' => (string) $idEliminar, 'modo' => 'eliminar', 'empresa' => '3', 'embed' => '1',
        'csrf' => $csrf($confirmarEliminar)];
    $sinCsrf = $request([], $confirmar, post: array_replace($postEliminar, ['csrf' => '']));
    comprobarStartup(str_contains($sinCsrf['body'], 'Solicitud no válida.')
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE idAcceso = $idEliminar")->fetchColumn() === 0,
        'Eliminar sin CSRF válido no debe modificar el acceso.');
    $idAjeno = (int) $pdo->query("SELECT idAcceso FROM accesos WHERE token = 'TokenPrueba'")->fetchColumn();
    $ajeno = $request([], $confirmar, post: array_replace($postEliminar, ['id' => (string) $idAjeno]));
    comprobarStartup(str_contains($ajeno['body'], 'Acceso no encontrado')
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE idAcceso = $idAjeno")->fetchColumn() === 0
        && $request([], $confirmar, post: array_replace($postEliminar, ['empresa' => '1']))['status'] === 403,
        'No debe permitir eliminar accesos de una empresa distinta o no vinculada.');
    $borrado = $request([], $confirmar, post: $postEliminar);
    $registro = $pdo->query("SELECT eliminado, habilitado, ejecutado, token FROM accesos WHERE idAcceso = $idEliminar")->fetch(PDO::FETCH_ASSOC);
    comprobarStartup($borrado['status'] === 303 && $borrado['location'] === 'busquedaAccesoRevocar?modo=eliminar&embed=1&empresa=3'
        && $registro !== false && (int) $registro['eliminado'] === 1 && (int) $registro['habilitado'] === 1
        && (int) $registro['ejecutado'] === 0 && $registro['token'] === 'EliminarPrueba'
        && str_contains($request(['token' => 'EliminarPrueba'], 'accesoPuerta')['body'], 'Vigente desde'),
        'Eliminar debe ocultar el registro sin modificar la validez del enlace.');
    $despuesEliminar = $request(['modo' => 'eliminar', 'empresa' => '3', 'embed' => '1'], $lista);
    comprobarStartup(str_contains($despuesEliminar['body'], 'El acceso se eliminó de la lista.')
        && !str_contains($despuesEliminar['body'], "revocarAcceso?id=$idEliminar&amp;modo=eliminar")
        && !str_contains($request(['modo' => 'eliminar', 'empresa' => '3'], $lista)['body'], 'El acceso se eliminó de la lista.')
        && str_contains($request([], $confirmar, post: $postEliminar)['body'], 'Acceso no encontrado'),
        'La lista debe confirmar una sola vez la eliminación y no mostrar accesos ocultos.');
    $pdo->exec("DELETE FROM accesos WHERE idAcceso = $idEliminar");

    foreach ([6] as $idEmpresa) {
        $getInhabilitada = ['id' => cifrarStartup((string) $idEmpresa)];
        $post['csrf'] = $csrf($request($getInhabilitada));
        $post['correoCuenta'] = "empresa$idEmpresa@example.test";
        $response = $request($getInhabilitada, post: $post);
        comprobarStartup($response['status'] === 422
            && (int) $pdo->query("SELECT inicio FROM empresas WHERE idEmpresa = $idEmpresa")->fetchColumn() === 1
            && (int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn() === 2,
            'El ingreso automatico permite una empresa deshabilitada.');
    }
    $getFallo = ['id' => cifrarStartup('4')];
    $post['csrf'] = $csrf($request($getFallo));
    $post['correoCuenta'] = 'fallo@example.test';
    $post['ingreso'] = 'manual';
    $pdo->exec("CREATE TRIGGER fallo_vinculo BEFORE INSERT ON empresas_cuentas
        BEGIN SELECT RAISE(ABORT, 'Fallo de vinculacion de prueba'); END");
    $response = $request($getFallo, post: $post);
    comprobarStartup($response['status'] === 500
        && (int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn() === 2
        && $pdo->query('SELECT nombreEmpresa FROM empresas WHERE idEmpresa = 4')->fetchColumn() === 'Fallo'
        && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 4')->fetchColumn() === 1,
        'El fallo de vinculacion no revierte todos los cambios.');
    $pdo->exec('DROP TRIGGER fallo_vinculo');
    $post['paisTelefono'] = 'NU';
    $post['telefonoContacto'] = '1234';
    $response = $request($getFallo, post: $post);
    comprobarStartup($response['status'] === 303 && $response['location'] === '../login'
        && $pdo->query('SELECT telefonoContacto FROM empresas WHERE idEmpresa = 4')->fetchColumn() === '+683 1234',
        'No guarda un numero nacional corto con un prefijo de un territorio adicional.');
    $sesion = json_decode($request([], 'sesion.php')['body'], true);
    comprobarStartup(!isset($sesion['usuario_id']),
        'El ingreso manual conserva la sesion de otra cuenta.');
    comprobarStartup($request(['id' => '1'], 'Startup/configuracionInicial.php')['status'] === 404,
        'Permite acceder directamente con un ID sin cifrar.');
    comprobarStartup($request($getFallo, mode: 'sin-clave')['status'] === 500,
        'Oculta la falta de configuracion de cifrado.');
    $getEmpresaCinco = ['id' => cifrarStartup('5')];
    $post['csrf'] = $csrf($request($getEmpresaCinco));
    $post['correoCuenta'] = 'empresa5@example.test';
    $post['ingreso'] = 'automatico';
    $response = $request($getEmpresaCinco, post: $post);
    comprobarStartup($response['status'] === 303 && $response['location'] === '../ModoOrquestista/Orquestista'
        && $request([], 'protegida.php')['status'] === 200,
        'Startup debe permitir el ingreso sin un campo de licencia de empresa.');
    $cookies = [];
    $formLogin = $request([], 'login');
    comprobarStartup($formLogin['status'] === 200
        && str_contains($formLogin['body'], '<title>Iniciar sesión | SIM</title>')
        && str_contains($formLogin['body'], '<h1>Bienvenido a SIM</h1>')
        && str_contains($formLogin['body'], '<footer>&copy; ' . date('Y') . ' SIM</footer>')
        && !str_contains($formLogin['body'], 'Puertas &amp; &lt;Prueba&gt;'),
        'La página de inicio de sesión debe mostrar SIM en el título, bienvenida y pie.');
    $loginEmpresaCinco = $request([], 'login', post: [
        'usuario' => 'empresa5@example.test', 'password' => 'ClaveSegura123!',
        'csrf' => $csrf($formLogin),
    ]);
    comprobarStartup($loginEmpresaCinco['location'] === 'ModoOrquestista/Orquestista'
        && $request([], 'protegida.php')['status'] === 200,
        'El login debe funcionar sin un campo de licencia de empresa.');

    $idCuentaMulti = (int) $pdo->query("SELECT idCuenta FROM cuentas WHERE correoCuenta = 'automatico@example.test'")->fetchColumn();
    $pdo->exec("INSERT INTO empresas_cuentas (idEmpresa, idCuenta, idCargo) VALUES (1, $idCuentaMulti, 1), (2, $idCuentaMulti, 1)");
    $pdo->exec("UPDATE empresas SET nombreEmpresa = 'ZZ Empresa uno' WHERE idEmpresa = 1");
    $pdo->exec("INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado, licenciaExpira) VALUES
        (1, 1, 1, '2099-12-31 00:00:00'), (1, 2, 1, '2099-12-31 00:00:00'),
        (2, 1, 1, '2000-01-01 00:00:00'), (2, 2, 1, '2000-01-01 00:00:00'),
        (3, 2, 1, '2099-12-31 00:00:00')");
    $cookies = [];
    $respuestaLogin = $request([], 'login', post: [
        'usuario' => 'automatico@example.test', 'password' => 'ClaveSegura123!',
        'csrf' => $csrf($request([], 'login')),
    ]);
    comprobarStartup($respuestaLogin['location'] === 'ModoOrquestista/Orquestista',
        'La cuenta multempresa debe iniciar sesión sin seleccionar empresa ni exigir licencia de empresa.');
    comprobarStartup((int) json_decode($request([], 'sesion.php')['body'], true)['empresa_id'] !== 1,
        'La prueba debe iniciar con otra empresa activa para comprobar el aislamiento.');
    $panelMulti = $request([], 'ModoOrquestista/Orquestista');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 0 WHERE idModulo IN (2, 3) AND idEmpresa IN (1, 2, 3)');
    $unModuloMulti = $request([], 'ModoOrquestista/Orquestista');
    comprobarStartup(preg_match('~<div class="group"><button type="button" class="item-btn empresa" aria-expanded="false">'
        . '(?:(?!</button>).)*<span class="label">Configurada</span>~s', $unModuloMulti['body']) === 1
        && !str_contains($unModuloMulti['body'], '<span class="label">GESTALO</span>')
        && !str_contains($unModuloMulti['body'], '<span class="label">Otro &amp; &lt;modulo&gt;</span>'),
        'Una cuenta con varias empresas no debe abrir automáticamente sus menús.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 1 WHERE idModulo IN (2, 3) AND idEmpresa IN (1, 2, 3)');
    $posicionesEmpresa = [];
    $iconosEmpresa = [];
    foreach (['Configurada', 'Empresa actualizada', 'ZZ Empresa uno'] as $nombreEmpresa) {
        $posicionesEmpresa[] = strpos($panelMulti['body'], '<span class="label">' . $nombreEmpresa . '</span>');
        preg_match('~<svg class="ico"[^>]*><path d="([^"]+)"/></svg><span class="label">'
            . preg_quote($nombreEmpresa, '~') . '</span>~', $panelMulti['body'], $iconoEmpresa);
        $iconosEmpresa[] = $iconoEmpresa[1] ?? null;
    }
    comprobarStartup(!in_array(false, $posicionesEmpresa, true)
        && $posicionesEmpresa[0] < $posicionesEmpresa[1] && $posicionesEmpresa[1] < $posicionesEmpresa[2]
        && count(array_filter($iconosEmpresa)) === 3 && count(array_unique($iconosEmpresa)) === 1,
        'Las empresas deben aparecer primero y usar el mismo icono.');
    $menuEmpresaDos = substr($panelMulti['body'], $posicionesEmpresa[0], $posicionesEmpresa[1] - $posicionesEmpresa[0]);
    $menuEmpresaTres = substr($panelMulti['body'], $posicionesEmpresa[1], $posicionesEmpresa[2] - $posicionesEmpresa[1]);
    $menuEmpresaUno = substr($panelMulti['body'], $posicionesEmpresa[2],
        strpos($panelMulti['body'], '<span class="label">Soporte</span>') - $posicionesEmpresa[2]);
    comprobarStartup(str_contains($menuEmpresaUno, 'empresa-1/puertas-prueba/locales/local-1')
        && str_contains($menuEmpresaUno, 'empresa-1/puertas-prueba/configuracion/locales')
        && !str_contains($menuEmpresaUno, 'empresa-3/puertas-prueba/locales/'),
        'La primera empresa debe contener sus módulos, configuración y lugares propios.');
    comprobarStartup(str_contains($menuEmpresaTres, 'empresa-3/puertas-prueba/locales/')
        && str_contains($menuEmpresaTres, 'empresa-3/gestalo/configuracion/locales')
        && !str_contains($menuEmpresaTres, 'empresa-1/puertas-prueba/'),
        'La tercera empresa debe contener únicamente sus propios módulos y lugares.');
    comprobarStartup(str_contains($menuEmpresaDos, 'La licencia del módulo expiró.')
        && !str_contains($menuEmpresaDos, 'empresa-2/modulo-2/configuracion')
        && !str_contains($menuEmpresaDos, 'empresa-2/puertas-prueba/dashboard'),
        'Cada empresa debe mostrar el aviso en sus módulos vencidos sin exponer sus funciones.');
    comprobarStartup(substr_count($panelMulti['body'], '<script src="../Modulos/OpenDoors/menuLateral.js"></script>') === 1,
        'El script del módulo no debe duplicarse al estar asignado a varias empresas.');
    $enlaceAnterior = $request(['seccion' => 'puertas-prueba/empresa-1/dashboard'], 'ModoOrquestista/Orquestista');
    comprobarStartup($enlaceAnterior['status'] === 302
        && rawurldecode($enlaceAnterior['location']) === '?seccion=empresa-1/puertas-prueba/dashboard',
        'Un enlace anterior multempresa debe conservar su empresa al redirigir.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 0 WHERE idEmpresa = 2');
    $sinModulosMulti = $request([], 'ModoOrquestista/Orquestista');
    comprobarStartup(str_contains($sinModulosMulti['body'], '<span class="label">Configurada</span>')
        && str_contains($sinModulosMulti['body'], 'No hay módulos asignados a esta empresa.')
        && !str_contains($sinModulosMulti['body'], 'empresa-2/modulo-2/configuracion'),
        'Una empresa sin módulos debe permanecer visible también en una cuenta multempresa.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 1 WHERE idEmpresa = 2');
    $seccionEmpresa = $request(['seccion' => 'empresa-1/puertas-prueba/dashboard'], 'ModoOrquestista/Orquestista');
    comprobarStartup(str_contains($seccionEmpresa['body'], 'OpenDoors/Dashboard/resumen?empresa=1&amp;embed=1'),
        'El submenu debe abrir la página con el contexto de la empresa seleccionada.');
    $seccionEliminarMulti = $request(['seccion' => 'empresa-1/puertas-prueba/accesos/eliminar'], 'ModoOrquestista/Orquestista');
    comprobarStartup(str_contains($seccionEliminarMulti['body'], 'OpenDoors/Accesos/busquedaAccesoRevocar?modo=eliminar&amp;empresa=1&amp;embed=1'),
        'El menú Eliminar debe conservar la empresa seleccionada.');
    $pdo->exec("INSERT INTO accesos (token, idLocal, idEmpresa, activoDesde, activoHasta)
        VALUES ('EliminarMulti', 1, 1, '2000-01-01 00:00:00', '2099-12-31 23:59:59')");
    $idEliminarMulti = (int) $pdo->lastInsertId();
    $confirmarMulti = $request(['id' => (string) $idEliminarMulti, 'modo' => 'eliminar', 'empresa' => '1', 'embed' => '1'], $confirmar);
    $postEliminarMulti = ['id' => (string) $idEliminarMulti, 'modo' => 'eliminar', 'empresa' => '1', 'embed' => '1',
        'csrf' => $csrf($confirmarMulti)];
    $otraEmpresa = $request([], $confirmar, post: array_replace($postEliminarMulti, ['empresa' => '3']));
    comprobarStartup(str_contains($otraEmpresa['body'], 'Acceso no encontrado')
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE idAcceso = $idEliminarMulti")->fetchColumn() === 0
        && $request([], $confirmar, post: array_replace($postEliminarMulti, ['empresa' => '2']))['status'] === 403,
        'No debe ocultar accesos de otra empresa vinculada ni operar con licencia vencida.');
    $borradoMulti = $request([], $confirmar, post: $postEliminarMulti);
    comprobarStartup($borradoMulti['status'] === 303 && str_contains($borradoMulti['location'], 'empresa=1')
        && (int) $pdo->query("SELECT eliminado FROM accesos WHERE idAcceso = $idEliminarMulti")->fetchColumn() === 1,
        'Eliminar debe modificar el acceso de la empresa elegida y conservar su contexto.');
    $pdo->exec("DELETE FROM accesos WHERE idAcceso = $idEliminarMulti");
    $selector = 'ModoOrquestista/OpenDoors/Accesos/SeleccionarLocalAcceso';
    $listaUno = $request(['empresa' => '1'], $selector);
    $listaTres = $request(['empresa' => '3'], $selector);
    comprobarStartup(str_contains($listaUno['body'], 'Local de prueba')
        && !str_contains($listaUno['body'], 'Local del anfitrion')
        && str_contains($listaTres['body'], 'Local del anfitrion')
        && !str_contains($listaTres['body'], 'Local de prueba'),
        'Los lugares de cada submenu deben pertenecer solo a su empresa.');
    comprobarStartup($request(['empresa' => '2'], $selector)['status'] === 403
        && $request(['empresa' => '5'], $selector)['status'] === 403,
        'No debe permitir módulos vencidos ni empresas ajenas a la cuenta.');
    comprobarStartup($request(['empresa' => '1'], $selector, post: ['empresa' => '3'])['status'] === 400,
        'No debe aceptar empresas distintas en la URL y el formulario.');
    $crear = 'ModoOrquestista/OpenDoors/Accesos/CrearAccesoLocal';
    $formulario = $request(['empresa' => '1', 'id' => '1'], $crear);
    comprobarStartup(str_contains($formulario['body'], 'name="empresa" value="1"')
        && str_contains($request(['empresa' => '1', 'id' => '3'], $crear)['body'], 'Local no encontrado'),
        'El formulario debe conservar la empresa y rechazar lugares de otra empresa.');
    $creacion = $request([], $crear, post: [
        'empresa' => '1', 'id' => '1', 'csrf' => $csrf($formulario),
        'activo_desde' => '2050-01-01T10:00', 'activo_hasta' => '2050-01-01T11:00',
    ]);
    comprobarStartup(str_contains($creacion['body'], 'Acceso creado correctamente')
        && (int) $pdo->query("SELECT COUNT(*) FROM accesos WHERE idEmpresa = 1 AND idLocal = 1 AND activoDesde LIKE '2050-01-01%'")->fetchColumn() === 1,
        'Crear acceso debe guardar la empresa del submenu, no otra empresa de la sesión.');
    $configEmpresa = $request(['empresa' => '1', 'id' => '1', 'embed' => '1'], 'ModoOrquestista/Configuracion/OpenDoors/configuracionLocal.php');
    comprobarStartup(str_contains($configEmpresa['body'], 'name="empresa" value="1"')
        && str_contains($configEmpresa['body'], 'Local de prueba')
        && $request(['empresa' => '1', 'id' => '3'], 'ModoOrquestista/Configuracion/OpenDoors/configuracionLocal.php')['status'] === 404,
        'La configuración debe conservar el contexto y rechazar lugares de otra empresa.');
    $pdo->exec("INSERT INTO microcontroladores (idMicrocontrolador, idLocal, idEmpresa, ultimaConsulta, habilitado)
        VALUES (500, 1, 1, datetime('now'), 1)");
    $fichaMulti = $request(['empresa' => '1', 'id' => '1'], 'ModoOrquestista/OpenDoors/Locales/localSeleccionado');
    $aperturaMulti = $request(['empresa' => '1', 'id' => '1'], 'ModoOrquestista/OpenDoors/Locales/localSeleccionado',
        post: ['empresa' => '1', 'accion' => 'abrir_puerta', 'csrf' => $csrf($fichaMulti)]);
    comprobarStartup($aperturaMulti['status'] === 302 && str_contains($aperturaMulti['location'], 'empresa=1')
        && (int) $pdo->query('SELECT accionar FROM locales WHERE idLocal = 1')->fetchColumn() === 1,
        'La apertura debe dirigirse al lugar y empresa del submenu.');
    $respuestaApi = $request(['cifrado' => cifrarStartup('500')], 'ApiSystem/api_microcontrolador');
    comprobarStartup($respuestaApi['status'] === 200 && (json_decode($respuestaApi['body'], true)['accionar'] ?? null) === 1,
        'La API del dispositivo debe recibir la orden de su empresa sin cambiar su interfaz.');
    $pdo->exec('UPDATE empresas_modulos SET habilitado = 0 WHERE idEmpresa = 1 AND idModulo = 1');
    comprobarStartup($request(['empresa' => '1'], $selector)['status'] === 403,
        'La revocación del módulo debe aplicarse a las solicitudes posteriores.');

    $pdo->exec("INSERT INTO empresas (idEmpresa, nombreEmpresa, duenoEmpresa, telefonoContacto, inicio, habilitado) VALUES
        (7, 'Empresa siete', 'Otro propietario', '+51000000000', 1, 1),
        (8, 'Empresa ocho', 'Otro propietario', '+51000000000', 1, 1),
        (9, 'Empresa nueve', 'Otro propietario', '+51000000000', 1, 1),
        (10, 'Empresa diez', 'Otro propietario', '+51000000000', 1, 1),
        (11, 'Empresa once', 'Otro propietario', '+51000000000', 1, 1),
        (12, 'Empresa doce', 'Otro propietario', '+51000000000', 1, 1)");
    $pdo->exec("INSERT OR REPLACE INTO soporte (idSoporte, telefonoContacto) VALUES (1, '+51987654321')");
    $idCuentaExistente = (int) $cuenta['idCuenta'];
    $hashOriginal = $cuenta['pwd'];
    $claveStartup = 'startup:' . $idCuentaExistente;
    require_once $root . '/util/Seguridad/intentos_login.php';
    comprobarStartup(claveIntentos($claveStartup) !== $claveStartup,
        'Los intentos de login no deben modificar el bloqueo de Startup.');
    $pdo->prepare('DELETE FROM intentos_login WHERE usuario = ?')->execute([$claveStartup]);
    $cuentasAntes = (int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn();
    $getExistente = ['id' => cifrarStartup('7')];
    $postExistente = [
        'nombreEmpresa' => 'Empresa vinculada', 'paisTelefono' => 'PE', 'telefonoContacto' => '999888777',
        'correoCuenta' => 'anfitrion@example.test', 'pwd' => 'ClaveIncorrecta',
        'pwdConfirmacion' => 'ClaveIncorrecta', 'ingreso' => 'automatico',
        'csrf' => $csrf($request($getExistente)),
    ];
    $confirmacionDistinta = $request($getExistente, post: array_replace($postExistente, [
        'pwdConfirmacion' => 'OtraClaveIncorrecta',
    ]));
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM intentos_login WHERE usuario = ?');
    $stmt->execute([$claveStartup]);
    comprobarStartup($confirmacionDistinta['status'] === 422
        && str_contains($confirmacionDistinta['body'], 'Las contrasenas no coinciden.')
        && (int) $stmt->fetchColumn() === 0
        && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 7')->fetchColumn() === 1,
        'Una confirmacion distinta no debe consumir intentos ni vincular una cuenta existente.');
    $stmt->closeCursor();
    for ($intento = 1; $intento <= 30; $intento++) {
        $fallo = $request($getExistente, post: $postExistente);
        comprobarStartup($fallo['status'] === ($intento === 30 ? 429 : 422)
            && str_contains($fallo['body'], 'la contrasena no coincide con la actual'),
            "El intento incorrecto $intento no fue registrado correctamente.");
    }
    $stmt = $pdo->prepare('SELECT intentos, bloqueadoHasta FROM intentos_login WHERE usuario = ?');
    $stmt->execute([$claveStartup]);
    $estadoIntentos = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    $segundosBloqueo = strtotime($estadoIntentos['bloqueadoHasta'] . ' UTC') - time();
    comprobarStartup((int) $estadoIntentos['intentos'] === 30 && $segundosBloqueo >= 1795 && $segundosBloqueo <= 1800
        && str_contains($fallo['body'], 'bloqueados por 30 minutos')
        && str_contains($fallo['body'], 'https://wa.me/51987654321'),
        'El bloqueo debe durar 30 minutos y ofrecer contacto con soporte.');
    $cookies = [];
    $getOtraEmpresa = ['id' => cifrarStartup('8')];
    $postExistente['csrf'] = $csrf($request($getOtraEmpresa));
    $postExistente['pwd'] = 'ClaveSegura123!';
    $postExistente['pwdConfirmacion'] = 'ClaveSegura123!';
    $bloqueadoOtraSesion = $request($getOtraEmpresa, post: $postExistente);
    comprobarStartup($bloqueadoOtraSesion['status'] === 429
        && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 8')->fetchColumn() === 1
        && (int) $pdo->query("SELECT COUNT(*) FROM empresas_cuentas WHERE idCuenta = $idCuentaExistente AND idEmpresa IN (7, 8)")->fetchColumn() === 0,
        'El bloqueo debe persistir entre sesiones y empresas incluso con la contraseña correcta.');
    $pdo->exec("UPDATE soporte SET telefonoContacto = '+51000000000' WHERE idSoporte = 1");
    comprobarStartup(str_contains($request($getOtraEmpresa, post: $postExistente)['body'], 'contacto de soporte no esta disponible'),
        'Debe informar cuando no hay un contacto de soporte configurado.');
    $pdo->exec("UPDATE soporte SET telefonoContacto = '+51987654321' WHERE idSoporte = 1");
    $pdo->prepare("UPDATE intentos_login SET bloqueadoHasta = '2000-01-01 00:00:00' WHERE usuario = ?")->execute([$claveStartup]);
    $postExistente['csrf'] = $csrf($request($getExistente));
    $vinculacion = $request($getExistente, post: $postExistente);
    $sesionExistente = json_decode($request([], 'sesion.php')['body'], true);
    comprobarStartup($vinculacion['status'] === 303 && $vinculacion['location'] === '../ModoOrquestista/Orquestista'
        && (int) $sesionExistente['usuario_id'] === $idCuentaExistente
        && $sesionExistente['nombre'] === $cuenta['nombreCuenta']
        && (int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn() === $cuentasAntes
        && $pdo->query("SELECT pwd FROM cuentas WHERE idCuenta = $idCuentaExistente")->fetchColumn() === $hashOriginal
        && (int) $pdo->query("SELECT idCargo FROM empresas_cuentas WHERE idEmpresa = 7 AND idCuenta = $idCuentaExistente")->fetchColumn() === 1,
        'La contraseña correcta debe vincular la cuenta existente sin modificarla ni duplicarla.');
    $stmt->execute([$claveStartup]);
    comprobarStartup($stmt->fetch() === false, 'El éxito debe limpiar los intentos fallidos.');
    unset($stmt);
    $postExistente['ingreso'] = 'manual';
    $postExistente['csrf'] = $csrf($request($getOtraEmpresa));
    $manualExistente = $request($getOtraEmpresa, post: $postExistente);
    comprobarStartup($manualExistente['status'] === 303 && $manualExistente['location'] === '../login'
        && (int) $pdo->query("SELECT idCargo FROM empresas_cuentas WHERE idEmpresa = 8 AND idCuenta = $idCuentaExistente")->fetchColumn() === 1
        && !isset(json_decode($request([], 'sesion.php')['body'], true)['usuario_id']),
        'La vinculación manual debe conservar el cargo y no iniciar sesión.');
    $pdo->exec('INSERT INTO cargos VALUES (2)');
    $pdo->exec("INSERT INTO empresas_cuentas (idEmpresa, idCuenta, idCargo) VALUES (9, $idCuentaExistente, 2)");
    $getCargo = ['id' => cifrarStartup('9')];
    $postExistente['csrf'] = $csrf($request($getCargo));
    $cargoDistinto = $request($getCargo, post: $postExistente);
    comprobarStartup($cargoDistinto['status'] === 422
        && (int) $pdo->query("SELECT idCargo FROM empresas_cuentas WHERE idEmpresa = 9 AND idCuenta = $idCuentaExistente")->fetchColumn() === 2
        && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 9')->fetchColumn() === 1,
        'No debe sobrescribirse un cargo existente ni consumirse el enlace.');
    $pdo->exec("INSERT INTO empresas_cuentas (idEmpresa, idCuenta, idCargo) VALUES (12, $idCuentaExistente, 1)");
    $getMismoCargo = ['id' => cifrarStartup('12')];
    $postExistente['csrf'] = $csrf($request($getMismoCargo));
    comprobarStartup($request($getMismoCargo, post: $postExistente)['location'] === '../login'
        && (int) $pdo->query("SELECT COUNT(*) FROM empresas_cuentas WHERE idEmpresa = 12 AND idCuenta = $idCuentaExistente")->fetchColumn() === 1,
        'Debe conservar un vínculo existente con el cargo Anfitrión sin duplicarlo.');
    $hashCorto = password_hash('corta', PASSWORD_ARGON2ID);
    $pdo->prepare('INSERT INTO cuentas (nombreCuenta, correoCuenta, pwd) VALUES (?, ?, ?)')
        ->execute(['Cuenta anterior', 'anterior@example.test', $hashCorto]);
    $getAnterior = ['id' => cifrarStartup('10')];
    $postExistente['csrf'] = $csrf($request($getAnterior));
    $postExistente['correoCuenta'] = 'anterior@example.test';
    $postExistente['pwd'] = 'corta';
    $postExistente['pwdConfirmacion'] = 'corta';
    comprobarStartup($request($getAnterior, post: $postExistente)['location'] === '../login',
        'Una contraseña anterior válida debe aceptarse aunque sea más corta que el mínimo actual.');

    $credenciales = ['usuario' => 'anfitrion@example.test', 'password' => 'ClaveSegura123!'];
    $cookies = [];
    $formulario = $request([], 'login');
    comprobarStartup(str_contains($formulario['body'], 'Mantener la sesión iniciada')
        && !preg_match('/name="recordar"[^>]*checked/', $formulario['body']),
        'La opcion de recordar debe mostrarse desmarcada.');
    $normal = $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario)]);
    comprobarStartup($normal['status'] === 302 && !isset($cookies['sim_recordar'])
        && (int) $pdo->query('SELECT COUNT(*) FROM sesiones_persistentes')->fetchColumn() === 0,
        'El inicio normal no debe crear una credencial persistente.');
    $request([], 'simular_inactividad.php');
    $sesionInactiva = $request([], 'protegida.php');
    comprobarStartup($sesionInactiva['status'] === 302
        && $sesionInactiva['location'] === 'https://puertas.example.test/instalacion/'
        && str_contains($request([], 'login')['body'], 'Tu sesión expiró. Inicia sesión nuevamente.'),
        'La sesion inactiva debe redirigir a la base y mostrar el aviso en el login.');
    unset($cookies['PHPSESSID']);
    comprobarStartup($request([], 'protegida.php')['status'] === 302, 'La sesion normal no debe sobrevivir al cierre del navegador.');

    $cookies = [];
    $formulario = $request([], 'login', 'https');
    $recordada = $request([], 'login', 'https', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $cookieOriginal = $cookies['sim_recordar'] ?? '';
    $registro = $pdo->query('SELECT * FROM sesiones_persistentes')->fetch(PDO::FETCH_ASSOC);
    $fechaEsperada = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('first day of +3 months');
    $fechaEsperada = $fechaEsperada->setDate((int) $fechaEsperada->format('Y'), (int) $fechaEsperada->format('m'),
        min((int) gmdate('d'), (int) $fechaEsperada->format('t')))->getTimestamp();
    $cabeceras = implode("\n", $recordada['headers']);
    comprobarStartup($recordada['status'] === 302 && $cookieOriginal !== ''
        && preg_match('/Set-Cookie: sim_recordar=.*; secure; HttpOnly; SameSite=Lax/i', $cabeceras)
        && abs((int) $registro['vence'] - $fechaEsperada) <= 5
        && !str_contains($cookieOriginal, $registro['validadorHash']),
        'La credencial debe expirar a los tres meses y guardar solo el hash.');
    unset($cookies['PHPSESSID']);
    comprobarStartup($request([], 'protegida.php')['status'] === 200
        && $cookies['sim_recordar'] !== $cookieOriginal,
        'Debe restaurar la sesion y rotar la credencial tras cerrar el navegador.');
    $cookieRotada = $cookies['sim_recordar'];
    $request([], 'simular_inactividad.php');
    comprobarStartup($request([], 'protegida.php')['status'] === 200,
        'La credencial recordada debe restaurar la sesion tras la inactividad.');
    $cookieRotada = $cookies['sim_recordar'];
    $cookieOriginal = $cookieRotada;
    unset($cookies['PHPSESSID']);
    $request([], 'protegida.php');
    $cookieRotada = $cookies['sim_recordar'];
    $cookies = ['sim_recordar' => $cookieOriginal];
    comprobarStartup($request([], 'protegida.php')['status'] === 200 && $cookies['sim_recordar'] === $cookieOriginal,
        'Una solicitud paralela con el validador anterior debe restaurarse sin sobrescribir la cookie rotada.');
    $cookies = ['sim_recordar' => $cookieRotada];
    $cookieManipulada = substr($cookieRotada, 0, -1) . (substr($cookieRotada, -1) === 'a' ? 'b' : 'a');
    $cookies['sim_recordar'] = $cookieManipulada;
    comprobarStartup($request([], 'protegida.php')['status'] === 302,
        'Una credencial manipulada no debe restaurar la sesion.');
    $cookies = ['sim_recordar' => $cookieRotada];
    comprobarStartup($request([], 'protegida.php')['status'] === 200, 'La manipulacion no debe revocar la credencial autentica.');
    $sesionRecordada = json_decode($request([], 'sesion.php')['body'], true);
    $cookieParaLogout = $cookies['sim_recordar'];
    unset($cookies['PHPSESSID']);
    comprobarStartup($request([], 'logout', post: ['csrf' => $sesionRecordada['csrf']])['status'] === 302
        && (int) $pdo->query('SELECT COUNT(*) FROM sesiones_persistentes')->fetchColumn() === 0,
        'Cerrar sesion debe revocar la credencial incluso si se perdio la sesion PHP.');
    $cookies = ['sim_recordar' => $cookieParaLogout];
    comprobarStartup($request([], 'protegida.php')['status'] === 302, 'Una credencial cerrada no debe restaurar la sesion.');

    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $dispositivoVencido = $cookies;
    $selectorVencido = substr($cookies['sim_recordar'], 0, 32);
    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $dispositivoVigente = $cookies;
    $selectorVigente = substr($cookies['sim_recordar'], 0, 32);
    $vencerSesion = $pdo->prepare('UPDATE sesiones_persistentes SET vence = ? WHERE selector = ?');
    $existeSesion = $pdo->prepare('SELECT COUNT(*) FROM sesiones_persistentes WHERE selector = ?');
    $vencerSesion->execute([time() - 1, $selectorVencido]);
    $vencerSesion->closeCursor();
    $cookies = $dispositivoVencido;
    $respuestaVencida = $request([], 'protegida.php');
    $existeSesion->execute([$selectorVencido]);
    $restantes = (int) $existeSesion->fetchColumn();
    $existeSesion->closeCursor();
    comprobarStartup($respuestaVencida['status'] === 302 && $restantes === 0,
        'Una sesion activa vencida debe finalizar y eliminar su registro.');
    $cookies = $dispositivoVigente;
    comprobarStartup($request([], 'protegida.php')['status'] === 200,
        'Eliminar una sesion vencida no debe afectar otro navegador vigente.');

    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $selectorVencido = substr($cookies['sim_recordar'], 0, 32);
    $vencerSesion->execute([time() - 1, $selectorVencido]);
    $vencerSesion->closeCursor();
    unset($cookies['PHPSESSID']);
    $respuestaVencida = $request([], 'protegida.php');
    $existeSesion->execute([$selectorVencido]);
    $restantes = (int) $existeSesion->fetchColumn();
    $existeSesion->closeCursor();
    comprobarStartup($respuestaVencida['status'] === 302 && $restantes === 0,
        'Al restaurar una sesion vencida se debe rechazar y eliminar su registro.');
    $existeSesion->execute([$selectorVigente]);
    $restantes = (int) $existeSesion->fetchColumn();
    $existeSesion->closeCursor();
    comprobarStartup($restantes === 1,
        'Al restaurar una sesion vencida no se debe eliminar otra sesion vigente.');
    $cookies = $dispositivoVigente;
    $sesionVigente = json_decode($request([], 'sesion.php')['body'], true);
    $request([], 'logout', post: ['csrf' => $sesionVigente['csrf']]);
    unset($vencerSesion, $existeSesion);
    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $pdo->exec("UPDATE cuentas SET habilitado = 0 WHERE idCuenta = $idCuentaExistente");
    comprobarStartup($request([], 'protegida.php')['status'] === 302, 'Una cuenta deshabilitada no debe conservar la sesion.');
    $pdo->exec("UPDATE cuentas SET habilitado = 1 WHERE idCuenta = $idCuentaExistente");

    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $empresasAntes = $pdo->query("SELECT idEmpresa, habilitado FROM empresas WHERE idEmpresa IN
        (SELECT idEmpresa FROM empresas_cuentas WHERE idCuenta = $idCuentaExistente)")->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("UPDATE empresas SET habilitado = 0 WHERE idEmpresa IN
        (SELECT idEmpresa FROM empresas_cuentas WHERE idCuenta = $idCuentaExistente)");
    comprobarStartup($request([], 'protegida.php')['status'] === 302,
        'Sin empresas habilitadas no debe conservarse la sesion recordada.');
    $restaurarEmpresa = $pdo->prepare('UPDATE empresas SET habilitado = ? WHERE idEmpresa = ?');
    foreach ($empresasAntes as $empresaAnterior) {
        $restaurarEmpresa->execute([$empresaAnterior['habilitado'], $empresaAnterior['idEmpresa']]);
    }
    unset($restaurarEmpresa);

    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $dispositivoA = $cookies;
    $pdo->exec('ALTER TABLE sesiones_persistentes RENAME TO sesiones_no_disponibles');
    comprobarStartup($request([], 'protegida.php')['status'] === 503,
        'Si falla la base de credenciales, no debe aceptarse ni descartarse silenciosamente la sesion.');
    $pdo->exec('ALTER TABLE sesiones_no_disponibles RENAME TO sesiones_persistentes');
    comprobarStartup($request([], 'protegida.php')['status'] === 200,
        'La sesion debe conservarse cuando vuelve a estar disponible la base de credenciales.');
    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $dispositivoB = $cookies;
    $sesionB = json_decode($request([], 'sesion.php')['body'], true);
    $request([], 'logout', post: ['csrf' => $sesionB['csrf']]);
    $cookies = $dispositivoA;
    comprobarStartup($request([], 'protegida.php')['status'] === 200,
        'Cerrar sesion en un navegador no debe cerrar los demas.');

    $cookies = [];
    $formulario = $request([], 'login');
    $request([], 'login', post: $credenciales + ['csrf' => $csrf($formulario), 'recordar' => '1']);
    $dispositivoB = $cookies;
    $pdo->exec("INSERT INTO recuperacion_password VALUES ($idCuentaExistente, 1, '2099-12-31 00:00:00')");
    $cookies = [];
    $request(['cuenta' => $idCuentaExistente], 'preparar_recuperacion.php');
    $formulario = $request([], 'nueva_password');
    $datosCambio = [
        'csrf' => $csrf($formulario), 'password' => 'OtraClaveSegura123!', 'password2' => 'OtraClaveSegura123!',
    ];
    $pdo->exec('ALTER TABLE sesiones_persistentes RENAME TO sesiones_no_disponibles');
    $cambio = $request([], 'nueva_password', post: $datosCambio);
    comprobarStartup($cambio['status'] === 302 && $cambio['location'] === 'nueva_password?sesiones=1'
        && password_verify('OtraClaveSegura123!', $pdo->query("SELECT pwd FROM cuentas WHERE idCuenta = $idCuentaExistente")->fetchColumn())
        && (int) $pdo->query('SELECT COUNT(*) FROM recuperacion_password')->fetchColumn() === 0,
        'La recuperación debe cambiar la contraseña aunque la tabla de sesiones no esté disponible.');
    $pdo->exec('ALTER TABLE sesiones_no_disponibles RENAME TO sesiones_persistentes');
    comprobarStartup((int) $pdo->query("SELECT COUNT(*) FROM sesiones_persistentes WHERE idCuenta = $idCuentaExistente")->fetchColumn() === 2,
        'La recuperación debe conservar las sesiones hasta que el usuario elija cerrarlas.');
    $formularioDecision = $request([], 'nueva_password');
    $conservar = $request([], 'nueva_password', post: [
        'csrf' => $csrf($formularioDecision), 'cerrar_sesiones' => 'no',
    ]);
    comprobarStartup($conservar['status'] === 302 && $conservar['location'] === 'login?cambiada=1'
        && (int) $pdo->query("SELECT COUNT(*) FROM sesiones_persistentes WHERE idCuenta = $idCuentaExistente")->fetchColumn() === 2,
        'Elegir No debe conservar las sesiones recordadas.');

    $pdo->exec("INSERT OR REPLACE INTO recuperacion_password VALUES ($idCuentaExistente, 1, '2099-12-31 00:00:00')");
    $cookies = [];
    $request(['cuenta' => $idCuentaExistente], 'preparar_recuperacion.php');
    $formulario = $request([], 'nueva_password');
    $cambio = $request([], 'nueva_password', post: [
        'csrf' => $csrf($formulario), 'password' => 'OtraClaveSegura123!', 'password2' => 'OtraClaveSegura123!',
    ]);
    comprobarStartup($cambio['status'] === 302 && $cambio['location'] === 'nueva_password?sesiones=1',
        'Una segunda recuperación debe volver a ofrecer la decision.');
    $formularioDecision = $request([], 'nueva_password');
    $datosDecision = ['csrf' => $csrf($formularioDecision), 'cerrar_sesiones' => 'si'];
    $pdo->exec('ALTER TABLE sesiones_persistentes RENAME TO sesiones_no_disponibles');
    $falloCierre = $request([], 'nueva_password', post: $datosDecision);
    comprobarStartup(str_contains($falloCierre['body'], 'No se pudieron cerrar las sesiones de otros dispositivos')
        && password_verify('OtraClaveSegura123!', $pdo->query("SELECT pwd FROM cuentas WHERE idCuenta = $idCuentaExistente")->fetchColumn()),
        'Debe informar si no puede eliminar las sesiones elegidas.');
    $pdo->exec('ALTER TABLE sesiones_no_disponibles RENAME TO sesiones_persistentes');
    $formularioDecision = $request([], 'nueva_password');
    $cierre = $request([], 'nueva_password', post: [
        'csrf' => $csrf($formularioDecision), 'cerrar_sesiones' => 'si',
    ]);
    comprobarStartup($cierre['status'] === 302 && $cierre['location'] === 'login?cambiada=1'
        && (int) $pdo->query("SELECT COUNT(*) FROM sesiones_persistentes WHERE idCuenta = $idCuentaExistente")->fetchColumn() === 0,
        'Elegir Sí debe revocar todas las credenciales recordadas de la cuenta.');
    foreach ([$dispositivoA, $dispositivoB] as $dispositivo) {
        $cookies = $dispositivo;
        comprobarStartup($request([], 'protegida.php')['status'] === 302,
            'El cambio de contrasena debe invalidar tambien las sesiones recordadas activas.');
    }

    $credencialesRevocacion = ['usuario' => 'anfitrion@example.test', 'password' => 'OtraClaveSegura123!'];
    $dispositivosRevocacion = [];
    foreach ([false, true] as $recordar) {
        $cookies = [];
        $formulario = $request([], 'login');
        $datosLogin = $credencialesRevocacion + ['csrf' => $csrf($formulario)];
        if ($recordar) {
            $datosLogin['recordar'] = '1';
        }
        comprobarStartup($request([], 'login', post: $datosLogin)['status'] === 302,
            'Debe iniciar una sesión normal o recordada antes de revocarla.');
        comprobarStartup($request([], 'protegida.php')['status'] === 200,
            'La nueva sesión debe ser válida antes del cierre administrativo.');
        $dispositivosRevocacion[] = $cookies;
        if ($recordar) {
            $dispositivosRevocacion[] = ['sim_recordar' => $cookies['sim_recordar']];
        }
    }
    $pdo->beginTransaction();
    $pdo->exec("UPDATE cuentas SET versionSesion = versionSesion + 1 WHERE idCuenta = $idCuentaExistente");
    $pdo->exec("DELETE FROM sesiones_persistentes WHERE idCuenta = $idCuentaExistente");
    $pdo->commit();
    foreach ($dispositivosRevocacion as $dispositivo) {
        $cookies = $dispositivo;
        comprobarStartup($request([], 'protegida.php')['status'] === 302,
            'El cierre administrativo debe rechazar sesiones normales, recordadas activas y restauración por cookie.');
    }
    $cookies = [];
    $formulario = $request([], 'login');
    comprobarStartup($request([], 'login', post: $credencialesRevocacion + ['csrf' => $csrf($formulario)])['status'] === 302
        && $request([], 'protegida.php')['status'] === 200,
        'Después del cierre debe poder iniciarse una nueva sesión con las mismas credenciales.');
    $request([], 'simular_sesion_anterior.php');
    comprobarStartup($request([], 'protegida.php')['status'] === 302,
        'Una sesión anterior al despliegue, sin versión, debe exigir iniciar sesión nuevamente.');

    $pdo->prepare('INSERT INTO cuentas (nombreCuenta, correoCuenta, pwd) VALUES (?, ?, ?)')
        ->execute(['Sin empresa', 'sinempresa@example.test', password_hash('ClaveSinEmpresa123!', PASSWORD_ARGON2ID)]);
    $idSinEmpresa = (int) $pdo->lastInsertId();
    $cookies = [];
    $formulario = $request([], 'login');
    $loginSinEmpresa = $request([], 'login', post: [
        'usuario' => 'sinempresa@example.test', 'password' => 'ClaveSinEmpresa123!',
        'csrf' => $csrf($formulario), 'recordar' => '1',
    ]);
    $panelSinEmpresa = $request([], 'ModoOrquestista/Orquestista');
    $sesionSinEmpresa = json_decode($request([], 'sesion.php')['body'], true);
    comprobarStartup($loginSinEmpresa['location'] === 'ModoOrquestista/Orquestista'
        && $panelSinEmpresa['status'] === 200 && !isset($sesionSinEmpresa['empresa_id'])
        && !str_contains($panelSinEmpresa['body'], '<span class="label">Puertas &amp; &lt;Prueba&gt;</span>')
        && !str_contains($panelSinEmpresa['body'], '<span class="label">GESTALO</span>'),
        'Una cuenta sin vínculos debe ingresar sin empresa ni menús de módulos.');
    unset($cookies['PHPSESSID']);
    comprobarStartup($request([], 'ModoOrquestista/Orquestista')['status'] === 200
        && !isset(json_decode($request([], 'sesion.php')['body'], true)['empresa_id'])
        && $request([], 'ModoOrquestista/OpenDoors/Dashboard/resumen')['status'] === 403,
        'Una cuenta sin vínculos debe restaurar su sesión sin acceso directo a módulos.');
    $pdo->exec("INSERT INTO empresas (idEmpresa, nombreEmpresa, duenoEmpresa, inicio, habilitado)
        VALUES (30, 'Empresa Vinculo Uno', 'Dueño', 0, 1), (31, 'Empresa Vinculo Dos', 'Dueño', 0, 1)");
    $pdo->exec("INSERT INTO empresas_cuentas (idEmpresa, idCuenta, idCargo, habilitado)
        VALUES (30, $idSinEmpresa, 1, 1), (31, $idSinEmpresa, 1, 1)");
    $pdo->exec("INSERT INTO empresas_modulos (idEmpresa, idModulo, habilitado)
        VALUES (30, 2, 1), (31, 2, 1)");
    $panelDosVinculos = $request([], 'ModoOrquestista/Orquestista');
    comprobarStartup(str_contains($panelDosVinculos['body'], 'Empresa Vinculo Uno')
        && str_contains($panelDosVinculos['body'], 'Empresa Vinculo Dos'),
        'Un nuevo vínculo habilitado debe aparecer sin volver a iniciar sesión.');
    $pdo->exec("UPDATE empresas_cuentas SET habilitado = 0 WHERE idCuenta = $idSinEmpresa AND idEmpresa = 30");
    $panelUnVinculo = $request([], 'ModoOrquestista/Orquestista');
    comprobarStartup($panelUnVinculo['status'] === 200
        && !str_contains($panelUnVinculo['body'], 'Empresa Vinculo Uno')
        && $request(['empresa' => '30'], 'ModoOrquestista/OpenDoors/Dashboard/resumen')['status'] === 403
        && (int) json_decode($request([], 'sesion.php')['body'], true)['empresa_id'] === 31,
        'Un vínculo deshabilitado no debe aparecer ni permitir acceso directo, conservando el otro.');
    $pdo->exec("UPDATE empresas_cuentas SET habilitado = 1 WHERE idCuenta = $idSinEmpresa AND idEmpresa = 30");
    comprobarStartup(str_contains($request([], 'ModoOrquestista/Orquestista')['body'], 'Empresa Vinculo Uno'),
        'Rehabilitar un vínculo debe restablecer su acceso en la siguiente petición.');
    $dispositivoConVinculos = $cookies;
    $pdo->exec("UPDATE empresas_cuentas SET habilitado = 0 WHERE idCuenta = $idSinEmpresa");
    $cookies = ['sim_recordar' => $dispositivoConVinculos['sim_recordar']];
    comprobarStartup($request([], 'protegida.php')['status'] === 302,
        'Una cookie persistente no debe restaurar una cuenta con todos sus vínculos deshabilitados.');
    $cookies = $dispositivoConVinculos;
    comprobarStartup($request([], 'protegida.php')['status'] === 302,
        'Una cuenta con vínculos pero todos deshabilitados debe perder la sesión.');
    $cookies = [];
    $formulario = $request([], 'login');
    $loginBloqueado = $request([], 'login', post: [
        'usuario' => 'sinempresa@example.test', 'password' => 'ClaveSinEmpresa123!',
        'csrf' => $csrf($formulario),
    ]);
    comprobarStartup($loginBloqueado['location'] !== 'ModoOrquestista/Orquestista'
        && str_contains($loginBloqueado['body'], 'deshabilitadas'),
        'El inicio de sesión debe rechazar los vínculos todos deshabilitados.');
    $pdo->exec("UPDATE empresas_cuentas SET habilitado = 1 WHERE idCuenta = $idSinEmpresa AND idEmpresa = 31");
    $cookies = [];
    $formulario = $request([], 'login');
    comprobarStartup($request([], 'login', post: [
        'usuario' => 'sinempresa@example.test', 'password' => 'ClaveSinEmpresa123!',
        'csrf' => $csrf($formulario),
    ])['location'] === 'ModoOrquestista/Orquestista',
        'Una cuenta debe poder ingresar al rehabilitar uno de sus vínculos.');

    $pdo->exec("INSERT INTO empresas (idEmpresa, nombreEmpresa, duenoEmpresa, inicio, habilitado)
        VALUES (32, 'Pendiente', 'Dueño', 1, 1)");
    $pdo->exec("INSERT INTO empresas_cuentas (idEmpresa, idCuenta, idCargo, habilitado)
        VALUES (32, $idSinEmpresa, 1, 0)");
    foreach (['manual', 'automatico'] as $ingreso) {
        $cookies = [];
        $inicioDeshabilitado = ['id' => cifrarStartup('32')];
        $formulario = $request($inicioDeshabilitado);
        $resultado = $request($inicioDeshabilitado, post: [
            'nombreEmpresa' => 'Pendiente', 'paisTelefono' => 'PE', 'telefonoContacto' => '999888777',
            'correoCuenta' => 'sinempresa@example.test', 'pwd' => 'ClaveSinEmpresa123!',
            'pwdConfirmacion' => 'ClaveSinEmpresa123!',
            'ingreso' => $ingreso, 'csrf' => $csrf($formulario),
        ]);
        comprobarStartup($resultado['status'] === 422
            && str_contains($resultado['body'], 'vinculacion con esta empresa esta deshabilitada')
            && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 32')->fetchColumn() === 1,
            'Startup no debe completar ni reactivar un vínculo deshabilitado.');
    }

    $pdo->exec('DROP TABLE intentos_login');
    $getSinControl = ['id' => cifrarStartup('11')];
    $postExistente['csrf'] = $csrf($request($getSinControl));
    $sinControl = $request($getSinControl, post: $postExistente);
    comprobarStartup($sinControl['status'] === 500
        && (int) $pdo->query('SELECT inicio FROM empresas WHERE idEmpresa = 11')->fetchColumn() === 1,
        'No debe vincular cuentas cuando el control de intentos no está disponible.');
    echo "OK: $checks comprobaciones.\n";
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    $pdo = null;
    if ($directorioSeguimientoAnterior === false) {
        putenv('OPENDOORS_SEGUIMIENTO_DIR');
    } else {
        putenv('OPENDOORS_SEGUIMIENTO_DIR=' . $directorioSeguimientoAnterior);
    }
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        if ($file->isDir()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($tmp);
}
