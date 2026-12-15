<?php
// Ejecutar: php tests\paginacion_http.php. Usa un servidor y SQLite temporales.
declare(strict_types=1);

$raiz = dirname(__DIR__);
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'od_paginacion_' . bin2hex(random_bytes(6));
$servidor = null;
$curl = null;

function verificarPaginacionHttp(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

function documentoPaginacion(string $html): DOMXPath
{
    $documento = new DOMDocument();
    $anterior = libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    return new DOMXPath($documento);
}

try {
    foreach (['util/Seguridad', 'Modulos/OpenDoors/Nucleo/util', 'Modulos/OpenDoors/Nucleo/Accesos', 'sessions'] as $carpeta) {
        mkdir($tmp . '/' . $carpeta, 0777, true);
    }
    foreach (['listado_accesos.php', 'vigencia_accesos.php'] as $archivo) {
        copy($raiz . '/Modulos/OpenDoors/Nucleo/util/' . $archivo, $tmp . '/Modulos/OpenDoors/Nucleo/util/' . $archivo);
    }
    foreach (['listarAccesos.php', 'busquedaAccesoRevocar.php', 'vetanaDelAcceso.php', 'revocarAcceso.php'] as $archivo) {
        copy($raiz . '/Modulos/OpenDoors/Nucleo/Accesos/' . $archivo, $tmp . '/Modulos/OpenDoors/Nucleo/Accesos/' . $archivo);
    }
    file_put_contents($tmp . '/util/Seguridad/verificar.php', <<<'PHP'
<?php
session_start();
function requerirSesion(): void { $_SESSION['usuario_id'] = 1; }
PHP);
    file_put_contents($tmp . '/util/Seguridad/modulos.php', <<<'PHP'
<?php
function empresaOpenDoors(): array { return ['id_empresa' => 1, 'nombre_empresa' => 'Empresa Uno']; }
function urlEmpresaOpenDoors(string $url, int $empresa): string {
    return isset($_GET['empresa']) || isset($_POST['empresa'])
        ? $url . (str_contains($url, '?') ? '&' : '?') . 'empresa=' . $empresa : $url;
}
$urlAccesoPuerta = '/accesoPuerta';
PHP);
    file_put_contents($tmp . '/Modulos/OpenDoors/Nucleo/util/db.php', <<<'PHP'
<?php
function getOpenDoorsPDO(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('sqlite:' . dirname(__DIR__, 4) . '/datos.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->sqliteCreateCollation('utf8mb4_unicode_ci', 'strcasecmp');
        $pdo->sqliteCreateFunction('CONCAT', static fn(...$valores): string => implode('', $valores));
    }
    return $pdo;
}
PHP);
    file_put_contents($tmp . '/router.php', <<<'PHP'
<?php
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/(listarAccesos|busquedaAccesoRevocar|vetanaDelAcceso|revocarAcceso)(?:\.php)?$~', $ruta, $m)) {
    require __DIR__ . '/Modulos/OpenDoors/Nucleo/Accesos/' . $m[1] . '.php';
    return true;
}
http_response_code(404);
echo 'No encontrado';
PHP);
    $pdo = new PDO('sqlite:' . $tmp . '/datos.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE v_od_locales (idLocal INTEGER, idEmpresa INTEGER, nombreLocal TEXT,
        direccionLocal TEXT, zonaHoraria TEXT, visible INTEGER)');
    $pdo->exec('CREATE TABLE v_od_accesos (idAcceso INTEGER, idLocal INTEGER, idEmpresa INTEGER, token TEXT,
        activoDesde TEXT, activoHasta TEXT, ejecutado INTEGER, habilitado INTEGER, eliminado INTEGER)');
    $pdo->exec("INSERT INTO v_od_locales VALUES (1, 1, 'Local principal', 'Calle', 'UTC', 1)");
    $insertar = $pdo->prepare('INSERT INTO v_od_accesos VALUES (?, 1, 1, ?, ?, ?, 0, 1, 0)');
    for ($i = 1; $i <= 51; $i++) {
        $insertar->execute([$i, 'token' . $i, '2026-01-01 00:00:00', '2099-01-01 00:00:00']);
    }

    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    verificarPaginacionHttp($socket !== false, 'No se pudo reservar el puerto de pruebas.');
    $direccion = stream_socket_get_name($socket, false);
    fclose($socket);
    $servidor = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $tmp . '/sessions',
        '-S', $direccion, '-t', $tmp, $tmp . '/router.php'], [
        0 => ['pipe', 'r'], 1 => ['file', $tmp . '/server.log', 'a'], 2 => ['file', $tmp . '/server.log', 'a'],
    ], $pipes);
    verificarPaginacionHttp(is_resource($servidor), 'No se pudo iniciar el servidor de pruebas.');
    fclose($pipes[0]);
    $curl = curl_init();
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE => '', CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_TIMEOUT => 5]);
    $request = static function (string $ruta, ?array $post = null) use ($curl, $direccion): array {
        curl_setopt($curl, CURLOPT_URL, 'http://' . $direccion . '/' . $ruta);
        if ($post === null) {
            curl_setopt($curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $respuesta = curl_exec($curl);
        if ($respuesta === false) {
            throw new RuntimeException('Falló la petición de prueba: ' . curl_error($curl));
        }
        $tamanoCabecera = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        return ['estado' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'cabeceras' => substr($respuesta, 0, $tamanoCabecera), 'html' => substr($respuesta, $tamanoCabecera)];
    };
    for ($i = 0; $i < 40; $i++) {
        $conexion = @fsockopen('127.0.0.1', (int) substr(strrchr($direccion, ':'), 1), $errno, $error, 0.1);
        if ($conexion) {
            fclose($conexion);
            break;
        }
        usleep(50000);
    }
    verificarPaginacionHttp($conexion !== false, 'El servidor de pruebas no respondió.');

    foreach (['listarAccesos', 'busquedaAccesoRevocar', 'busquedaAccesoRevocar?modo=eliminar'] as $ruta) {
        $separador = str_contains($ruta, '?') ? '&' : '?';
        $respuesta = $request($ruta . $separador . 'empresa=1&embed=1&pagina=2');
        $doc = documentoPaginacion($respuesta['html']);
        verificarPaginacionHttp($respuesta['estado'] === 200 && $doc->query('//tbody[@id="cuerpo"]/tr')->length === 25
            && str_contains($respuesta['html'], 'Página 2 de 3')
            && $doc->query('//button[@type="submit" and text()="Buscar"]')->length === 1,
            'La página 2 debe contener 25 filas y el formulario de búsqueda: ' . $ruta);
        $enlace = $doc->query('//tbody[@id="cuerpo"]/tr[1]//a')->item(0)->getAttribute('href');
        verificarPaginacionHttp(str_contains($enlace, 'pagina=2') && str_contains($enlace, 'empresa=1'),
            'El detalle debe conservar página y empresa.');
        $detalle = $request($enlace);
        $detalleDoc = documentoPaginacion($detalle['html']);
        verificarPaginacionHttp($detalle['estado'] === 200
            && $detalleDoc->query('//input[@name="pagina" and @value="2"]')->length === 1,
            'El formulario del detalle debe conservar la página.');
    }
    $filtrado = $request('busquedaAccesoRevocar?empresa=1&embed=1&f_id=1');
    $filtradoDoc = documentoPaginacion($filtrado['html']);
    verificarPaginacionHttp($filtradoDoc->query('//tbody[@id="cuerpo"]/tr')->length === 15
        && str_contains($filtrado['html'], '15 acceso(s) encontrado(s)'),
        'La búsqueda debe incluir coincidencias de todas las páginas.');
    $sinResultados = $request('listarAccesos?empresa=1&f_id=999');
    verificarPaginacionHttp(str_contains($sinResultados['html'], 'Ningún acceso coincide')
        && documentoPaginacion($sinResultados['html'])->query('//input[@name="f_id" and @value="999"]')->length === 1,
        'Un filtro sin resultados debe permanecer disponible.');
    $detalle = $request('revocarAcceso?id=26&empresa=1&embed=1&origen=busqueda&pagina=2&f_local=Local');
    $detalleDoc = documentoPaginacion($detalle['html']);
    $csrf = $detalleDoc->query('//input[@name="csrf"]')->item(0)->getAttribute('value');
    $cambio = $request('revocarAcceso', ['id' => '26', 'empresa' => '1', 'embed' => '1',
        'origen' => 'busqueda', 'pagina' => '2', 'f_local' => 'Local', 'csrf' => $csrf]);
    verificarPaginacionHttp($cambio['estado'] === 302 && str_contains($cambio['cabeceras'], 'pagina=2')
        && str_contains($cambio['cabeceras'], 'f_local=Local')
        && (int) $pdo->query('SELECT habilitado FROM v_od_accesos WHERE idAcceso = 26')->fetchColumn() === 0,
        'Habilitar o deshabilitar debe conservar página y filtros.');
    $detalle = $request('vetanaDelAcceso?id=26&empresa=1&embed=1&pagina=2&f_local=Local');
    $detalleDoc = documentoPaginacion($detalle['html']);
    $csrf = $detalleDoc->query('//input[@name="csrf"]')->item(0)->getAttribute('value');
    $actualizar = $request('vetanaDelAcceso', ['id' => '26', 'empresa' => '1', 'embed' => '1',
        'pagina' => '2', 'f_local' => 'Local', 'csrf' => $csrf, 'accion' => 'actualizar',
        'id_local' => '1', 'activo_desde' => '2026-01-01T00:00:00', 'activo_hasta' => '2099-01-01T00:00:00']);
    verificarPaginacionHttp($actualizar['estado'] === 303 && str_contains($actualizar['cabeceras'], 'pagina=2')
        && str_contains($actualizar['cabeceras'], 'f_local=Local'),
        'Actualizar un acceso debe conservar la página y los filtros.');
    $detalle = $request('revocarAcceso?id=1&empresa=1&embed=1&modo=eliminar&pagina=3');
    $detalleDoc = documentoPaginacion($detalle['html']);
    $csrf = $detalleDoc->query('//input[@name="csrf"]')->item(0)->getAttribute('value');
    $borrar = $request('revocarAcceso', ['id' => '1', 'empresa' => '1', 'embed' => '1',
        'modo' => 'eliminar', 'pagina' => '3', 'csrf' => $csrf]);
    $ultima = $request('busquedaAccesoRevocar?empresa=1&embed=1&modo=eliminar&pagina=3');
    verificarPaginacionHttp($borrar['estado'] === 303 && str_contains($borrar['cabeceras'], 'pagina=3')
        && str_contains($ultima['html'], 'Página 2 de 2')
        && documentoPaginacion($ultima['html'])->query('//tbody[@id="cuerpo"]/tr')->length === 25,
        'Al eliminar la última fila se debe volver a la última página existente.');
    echo "OK: páginas, filtros y regreso desde los detalles.\n";
} finally {
    if ($curl) curl_close($curl);
    if (is_resource($servidor)) {
        proc_terminate($servidor);
        proc_close($servidor);
    }
    $insertar = null;
    $pdo = null;
    if (is_dir($tmp)) {
        $archivos = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($archivos as $archivo) {
            $archivo->isDir() ? rmdir($archivo->getPathname()) : unlink($archivo->getPathname());
        }
        rmdir($tmp);
    }
}
