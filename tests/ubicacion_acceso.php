<?php
declare(strict_types=1);

require_once __DIR__ . '/../Modulos/OpenDoors/Nucleo/util/ubicacion_acceso.php';

function comprobarUbicacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$lat50m = rad2deg(50 / 6371000);
comprobarUbicacion(validarUbicacionAcceso(0, 0, 0, 0, 0) === null, 'Las coordenadas cero deben ser válidas.');
comprobarUbicacion(validarUbicacionAcceso(0, 0, $lat50m, 0, 0) === null, 'Debe aceptar exactamente 50 m.');
comprobarUbicacion(validarUbicacionAcceso(0, 0, $lat50m * 0.999, 0, 0) === null, 'Debe aceptar menos de 50 m.');
comprobarUbicacion(validarUbicacionAcceso(0, 0, $lat50m * 1.001, 0, 0) !== null, 'Debe rechazar más de 50 m sin tolerancia.');
comprobarUbicacion(validarUbicacionAcceso(0, 0, rad2deg(60 / 6371000), 0, 10) === null,
    'Debe aceptar exactamente 50 m más precisión.');
comprobarUbicacion(validarUbicacionAcceso(0, 0, $lat50m * 1.19, 0, 10) === null, 'Debe aceptar la tolerancia de precisión.');
comprobarUbicacion(validarUbicacionAcceso(0, 0, $lat50m * 1.21, 0, 10) !== null, 'Debe rechazar fuera de 50 m más precisión.');
comprobarUbicacion(validarUbicacionAcceso(null, 0, null, null, null) === null
    && validarUbicacionAcceso(0, null, null, null, null) === null,
    'Debe omitir el GPS si alguna coordenada del lugar es NULL.');
comprobarUbicacion(validarUbicacionAcceso(91, 0, 0, 0, 0) !== null,
    'Debe rechazar coordenadas definidas pero inválidas.');
foreach ([[91, 0, 1], [0, 181, 1], [0, 0, -1], [0, 0, '1e999'], [[], 0, 1]] as [$lat, $lon, $precision]) {
    comprobarUbicacion(validarUbicacionAcceso(0, 0, $lat, $lon, $precision) !== null, 'Debe rechazar ubicaciones inválidas.');
}

$raiz = dirname(__DIR__);
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'od_ubicacion_' . bin2hex(random_bytes(6));
$directorios = [$tmp, $tmp . '/Modulos', $tmp . '/Modulos/OpenDoors', $tmp . '/Modulos/OpenDoors/Configuracion', $tmp . '/Modulos/OpenDoors/Nucleo',
    $tmp . '/Modulos/OpenDoors/Nucleo/util', $tmp . '/Modulos/OpenDoors/Nucleo/ApiSystem',
    $tmp . '/util', $tmp . '/util/Seguridad', $tmp . '/util/Configuracion', $tmp . '/util/BaseDatos'];
$archivos = [];
$variableAnterior = getenv('OD_GPS_TEST_DB');
try {
    foreach ($directorios as $directorio) {
        if (!mkdir($directorio)) throw new RuntimeException('No se pudo crear el directorio de prueba.');
    }
    $copias = [
        'Modulos/OpenDoors/Configuracion/comunLocales.php',
        'Modulos/OpenDoors/Configuracion/locales.php',
        'Modulos/OpenDoors/Configuracion/configuracionLocal.php',
        'Modulos/OpenDoors/Nucleo/accesoPuerta.php',
        'Modulos/OpenDoors/Nucleo/ApiSystem/ordenDeApertura_porLinkAcceso.php',
        'Modulos/OpenDoors/Nucleo/util/ubicacion_acceso.php',
        'Modulos/OpenDoors/Nucleo/util/vigencia_accesos.php',
        'Modulos/OpenDoors/Nucleo/util/aperturas.php',
        'Modulos/OpenDoors/Nucleo/util/estado_temporal.php',
        'Modulos/OpenDoors/Nucleo/util/estado_dispositivo.php',
        'Modulos/OpenDoors/Nucleo/util/monitor_apertura.php',
    ];
    foreach ($copias as $archivo) {
        $contenido = file_get_contents($raiz . '/' . $archivo);
        if ($contenido === false) throw new RuntimeException('No se pudo leer un archivo de prueba.');
        $contenido = str_replace([' FOR UPDATE', 'UTC_TIMESTAMP()'], ['', 'CURRENT_TIMESTAMP'], $contenido);
        if (str_ends_with($archivo, 'estado_dispositivo.php')) {
            $contenido = str_replace('TIMESTAMPDIFF(SECOND, m.ultimaConsulta, CURRENT_TIMESTAMP)', '0', $contenido);
        }
        file_put_contents($tmp . '/' . $archivo, $contenido);
        $archivos[] = $tmp . '/' . $archivo;
    }
    $stubs = [
        'Modulos/OpenDoors/Nucleo/util/db.php' => <<<'PHP'
<?php
function getOpenDoorsPDO(): PDO {
    static $pdo;
    return $pdo ??= new PDO('sqlite:' . getenv('OD_GPS_TEST_DB'), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
}
function validarLicenciaOpenDoors(PDO $pdo, int $empresa): void {}
PHP,
        'Modulos/OpenDoors/Nucleo/util/iniciar_seguimiento.php' => '<?php function iniciarSeguimientoApertura(int $l, int $e, string $s): void {}',
        'util/Seguridad/estado_modulo.php' => '<?php function requerirModuloGlobal(string $n, bool $j = false): void {}',
        'util/Seguridad/verificar.php' => '<?php function iniciarSesionSegura(): void {} function requerirSesion(): void { session_start(); }',
        'util/Seguridad/modulos.php' => '<?php function empresaOpenDoors(): array { return ["id_empresa" => 1, "nombre_empresa" => "Empresa"]; } function urlEmpresaOpenDoors(string $url, int $idEmpresa): string { return $url; }',
        'util/BaseDatos/db.php' => '<?php',
        'util/Configuracion/DatosWeb.php' => '<?php $urlBase = ""; $nombreWeb = "Prueba"; $urlApiOrdenApertura = "/orden"; $urlAccesoPuerta = "/acceso";',
    ];
    foreach ($stubs as $archivo => $contenido) {
        file_put_contents($tmp . '/' . $archivo, $contenido);
        $archivos[] = $tmp . '/' . $archivo;
    }
    $base = $tmp . '/prueba.sqlite';
    $pdo = new PDO('sqlite:' . $base, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $archivos[] = $base;
    $pdo->exec("CREATE TABLE v_od_locales (idLocal INTEGER, idEmpresa INTEGER, nombreLocal TEXT, direccionLocal TEXT,
        zonaHoraria TEXT, latitud TEXT, longitud TEXT, visible INTEGER, habilitado INTEGER, accionar INTEGER,
        aperturaId TEXT, aperturaEstado TEXT, aperturaVenceEn TEXT, aperturaIdAcceso INTEGER)");
    $pdo->exec("CREATE TABLE v_od_accesos (idAcceso INTEGER, idLocal INTEGER, idEmpresa INTEGER, token TEXT,
        activoDesde TEXT, activoHasta TEXT, habilitado INTEGER, ejecutado INTEGER)");
    $pdo->exec("CREATE TABLE v_od_microcontroladores (idLocal INTEGER, idEmpresa INTEGER, habilitado INTEGER,
        ultimaConsulta TEXT, cantidadAperturasExitosas INTEGER, cantidadAperturasFallidas INTEGER, ultimaApertura TEXT)");
    $pdo->exec("INSERT INTO v_od_locales VALUES (1, 1, 'Lugar', 'Dirección', 'UTC', 0, 0, 1, 1, 0, NULL, NULL, NULL, NULL)");
    $pdo->exec("INSERT INTO v_od_accesos VALUES (1, 1, 1, 'Prueba', '2000-01-01 00:00:00', '2099-01-01 00:00:00', 1, 0)");
    $pdo->exec("INSERT INTO v_od_microcontroladores VALUES (1, 1, 1, CURRENT_TIMESTAMP, 0, 0, NULL)");
    putenv('OD_GPS_TEST_DB=' . $base);

    $solicitar = static function (string $ruta, array $post, array $get = []) use ($tmp): array {
        $codigo = <<<'PHP'
$_SERVER['REQUEST_METHOD'] = $argv[2] === 'GET' ? 'GET' : 'POST';
$_POST = json_decode(base64_decode($argv[3]), true);
$_GET = json_decode(base64_decode($argv[4]), true);
register_shutdown_function(static function (): void { echo "\nHTTP_TEST_STATUS:" . (http_response_code() ?: 200); });
require $argv[1];
PHP;
        $proceso = proc_open([PHP_BINARY, '-r', $codigo, $tmp . '/' . $ruta, $post ? 'POST' : 'GET',
            base64_encode(json_encode($post, JSON_THROW_ON_ERROR)), base64_encode(json_encode($get, JSON_THROW_ON_ERROR))],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proceso)) throw new RuntimeException('No se pudo ejecutar la petición de prueba.');
        fclose($pipes[0]);
        $salida = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigoSalida = proc_close($proceso);
        if ($codigoSalida !== 0 || !preg_match('/\nHTTP_TEST_STATUS:(\d+)$/', $salida, $coincidencia)) {
            throw new RuntimeException('Falló la petición de prueba: ' . $error . ' ' . $salida);
        }
        return [(int) $coincidencia[1], substr($salida, 0, -strlen($coincidencia[0]))];
    };

    $pagina = 'Modulos/OpenDoors/Nucleo/accesoPuerta.php';
    $api = 'Modulos/OpenDoors/Nucleo/ApiSystem/ordenDeApertura_porLinkAcceso.php';
    $listaConfig = 'Modulos/OpenDoors/Configuracion/locales.php';
    $fichaConfig = 'Modulos/OpenDoors/Configuracion/configuracionLocal.php';
    $pdo->exec('UPDATE v_od_locales SET latitud = NULL, longitud = NULL');
    [$estado, $lista] = $solicitar($listaConfig, []);
    [$estadoFicha, $ficha] = $solicitar($fichaConfig, [], ['id' => 1]);
    comprobarUbicacion($estado === 200 && $estadoFicha === 200
        && str_contains($lista, '<dt>Latitud</dt><dd>No indicado</dd>')
        && str_contains($lista, '<dt>Longitud</dt><dd>No indicado</dd>')
        && str_contains($lista, '<dt>Visible en OpenDoors</dt><dd>Sí</dd>')
        && str_contains($ficha, '<label for="visible">Visible en OpenDoors</label>')
        && str_contains($ficha, '<option value="1" selected>Sí</option>')
        && str_contains($ficha, 'id="latitud" value="No indicado" readonly')
        && str_contains($ficha, 'id="longitud" value="No indicado" readonly'),
        'La configuración debe indicar cuando faltan ambas coordenadas.');
    $pdo->exec("UPDATE v_od_locales SET latitud = NULL, longitud = '0.0000000'");
    [$estado, $lista] = $solicitar($listaConfig, []);
    [$estadoFicha, $ficha] = $solicitar($fichaConfig, [], ['id' => 1]);
    comprobarUbicacion($estado === 200 && $estadoFicha === 200
        && str_contains($lista, '<dt>Latitud</dt><dd>No indicado</dd>')
        && str_contains($lista, '<dt>Longitud</dt><dd>0.0000000</dd>')
        && str_contains($ficha, 'id="latitud" value="No indicado" readonly')
        && str_contains($ficha, 'id="longitud" value="0.0000000" readonly'),
        'La configuración debe mostrar cada coordenada, incluyendo cero y valores nulos.');
    $pdo->exec("UPDATE v_od_locales SET latitud = '-12.1234567', longitud = NULL");
    [$estado, $lista] = $solicitar($listaConfig, []);
    [$estadoFicha, $ficha] = $solicitar($fichaConfig, [], ['id' => 1]);
    comprobarUbicacion($estado === 200 && $estadoFicha === 200
        && str_contains($lista, '<dt>Latitud</dt><dd>-12.1234567</dd>')
        && str_contains($lista, '<dt>Longitud</dt><dd>No indicado</dd>')
        && str_contains($ficha, 'id="latitud" value="-12.1234567" readonly')
        && str_contains($ficha, 'id="longitud" value="No indicado" readonly'),
        'La configuración debe mostrar la longitud nula independientemente de la latitud.');
    $gps = ['latitud' => '0', 'longitud' => '0', 'precision' => '1'];
    foreach ([[null, null], [null, 0], [0, null]] as [$latitud, $longitud]) {
        $stmt = $pdo->prepare('UPDATE v_od_locales SET latitud = ?, longitud = ?');
        $stmt->execute([$latitud, $longitud]);
        [, $html] = $solicitar($pagina, [], ['token' => 'Prueba']);
        $consulta = $solicitar($pagina, ['accion' => 'validar', 'token' => 'Prueba']);
        comprobarUbicacion(!str_contains($html, 'id="btnAbrir" disabled')
            && str_contains($html, 'data-ubicacion="0"')
            && (json_decode($consulta[1], true)['valido'] ?? false) === true,
            'Debe permitir abrir sin GPS si alguna coordenada del lugar es NULL.');
        [$estado] = $solicitar($api, ['token' => 'Prueba']);
        comprobarUbicacion($estado === 200, 'La API debe emitir la orden sin GPS si falta una coordenada.');
        $pdo->exec('UPDATE v_od_locales SET accionar = 0, aperturaId = NULL, aperturaEstado = NULL,
            aperturaVenceEn = NULL, aperturaIdAcceso = NULL');
    }
    $pdo->exec('UPDATE v_od_locales SET latitud = 0, longitud = 0');
    [, $body] = $solicitar($pagina, ['accion' => 'validar', 'token' => 'Prueba'] + $gps);
    comprobarUbicacion((json_decode($body, true)['valido'] ?? false) === true, 'Debe aceptar la posición próxima.');
    $pdo->exec('UPDATE v_od_locales SET latitud = NULL');
    [$estado] = $solicitar($api, ['token' => 'Prueba']);
    comprobarUbicacion($estado === 200, 'La API debe omitir la validación GPS si latitud es NULL.');
    $pdo->exec('UPDATE v_od_locales SET accionar = 0, aperturaId = NULL, aperturaEstado = NULL,
        aperturaVenceEn = NULL, aperturaIdAcceso = NULL');
    $pdo->exec('UPDATE v_od_locales SET latitud = 0');
    [$estado, $body] = $solicitar($api, ['token' => 'Prueba', 'latitud' => '0.001', 'longitud' => '0', 'precision' => '1']);
    comprobarUbicacion($estado === 409 && str_contains($body, 'fuera del área permitida')
        && (int) $pdo->query('SELECT accionar FROM v_od_locales')->fetchColumn() === 0,
        'La ubicación al ejecutar debe rechazarse si cambió y no debe emitirse la orden.');
    [$estado] = $solicitar($api, ['token' => 'Prueba']);
    comprobarUbicacion($estado === 409, 'La API no debe aceptar una orden sin ubicación.');
    $pdo->exec('UPDATE v_od_microcontroladores SET habilitado = 0');
    [$estado, $body] = $solicitar($api, ['token' => 'Prueba'] + $gps);
    comprobarUbicacion($estado === 409 && str_contains($body, 'deshabilitado')
        && (int) $pdo->query('SELECT ejecutado FROM v_od_accesos')->fetchColumn() === 0,
        'La ubicación válida no debe omitir la validación del dispositivo ni consumir el acceso.');
    $pdo->exec('UPDATE v_od_microcontroladores SET habilitado = 1');
    [$estado] = $solicitar($api, ['token' => 'Prueba'] + $gps);
    comprobarUbicacion($estado === 200 && (int) $pdo->query('SELECT accionar FROM v_od_locales')->fetchColumn() === 1,
        'La API debe emitir la orden con ubicación válida.');
    $pdo->exec('UPDATE v_od_locales SET visible = 0');
    [$estado, $body] = $solicitar($api, ['token' => 'Prueba'] + $gps);
    comprobarUbicacion($estado === 404 && (int) $pdo->query('SELECT ejecutado FROM v_od_accesos')->fetchColumn() === 0,
        'Un acceso asociado a un lugar no visible no debe emitir una orden ni consumirse.');
    echo "OK: validación GPS y flujo de acceso.\n";
} finally {
    $stmt = null;
    $pdo = null;
    $variableAnterior === false ? putenv('OD_GPS_TEST_DB') : putenv('OD_GPS_TEST_DB=' . $variableAnterior);
    foreach (array_reverse($archivos) as $archivo) {
        if (is_file($archivo)) unlink($archivo);
    }
    foreach (array_reverse($directorios) as $directorio) {
        if (is_dir($directorio)) rmdir($directorio);
    }
}
