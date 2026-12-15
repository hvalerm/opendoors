<?php
// php tests\paginacion_accesos.php [puerto MariaDB local aislado]
// Sin puerto usa SQLite en memoria; con puerto usa tablas temporales en test.
declare(strict_types=1);

require __DIR__ . '/../Modulos/OpenDoors/Nucleo/util/vigencia_accesos.php';
require __DIR__ . '/../Modulos/OpenDoors/Nucleo/util/listado_accesos.php';

function comprobarPaginacion(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

$puerto = $argv[1] ?? '';
if ($puerto !== '' && (!ctype_digit($puerto) || (int) $puerto < 1024 || (int) $puerto > 65535)) {
    throw new InvalidArgumentException('Indicar un puerto local de prueba válido.');
}
$mysql = $puerto !== '';
$dsn = $mysql ? "mysql:host=127.0.0.1;port=$puerto;dbname=test;charset=utf8mb4" : 'sqlite::memory:';
$pdo = new PDO($dsn, $mysql ? 'root' : null, $mysql ? '' : null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if (!$mysql) {
    $pdo->sqliteCreateCollation('utf8mb4_unicode_ci', 'strcasecmp');
    $pdo->sqliteCreateFunction('CONCAT', static fn(...$valores): string => implode('', $valores));
}
$pdo->exec('CREATE TEMPORARY TABLE v_od_locales (idLocal INTEGER, idEmpresa INTEGER, nombreLocal VARCHAR(255), direccionLocal VARCHAR(255), zonaHoraria VARCHAR(255), visible INTEGER)');
$pdo->exec('CREATE TEMPORARY TABLE v_od_accesos (idAcceso INTEGER, idLocal INTEGER, idEmpresa INTEGER,
    activoDesde DATETIME, activoHasta DATETIME, ejecutado INTEGER, habilitado INTEGER, eliminado INTEGER)');
$pdo->exec("INSERT INTO v_od_locales VALUES
    (1, 1, 'Lócal principal', 'Calle 100%', 'America/Los_Angeles', 1),
    (2, 1, 'Otro local', 'Direccion', 'UTC', 1),
    (3, 2, 'Local ajeno', 'Direccion', 'UTC', 1),
    (4, 1, 'Local no visible', 'Direccion', 'UTC', 0)");
$insertar = $pdo->prepare('INSERT INTO v_od_accesos VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
for ($id = 1; $id <= 57; $id++) {
    $insertar->execute([$id, $id % 2 ? 1 : 2, 1, '2026-01-02 02:00:00',
        '2026-01-03 02:00:00', $id % 2, 1, 0]);
}
$insertar->execute([100, 3, 2, '2026-01-02 02:00:00', '2026-01-03 02:00:00', 0, 1, 0]);
$insertar->execute([101, 1, 1, '2026-01-02 02:00:00', '2026-01-03 02:00:00', 0, 1, 1]);
$insertar->execute([102, 4, 1, '2026-01-02 02:00:00', '2026-01-03 02:00:00', 0, 1, 0]);

$consultar = static function (array $parametros, bool $direccion = true) use ($pdo): array {
    return consultarListadoAccesos($pdo, 1, 'Empresa Uno', parametrosListadoAccesos($parametros), $direccion);
};
$primera = $consultar([]);
$segunda = $consultar(['pagina' => '2']);
$ultima = $consultar(['pagina' => '999']);
comprobarPaginacion($primera['total'] === 57 && count($primera['accesos']) === 25
    && $primera['accesos'][0]['id_acceso'] === 57 && $primera['accesos'][24]['id_acceso'] === 33,
    'La primera página debe contener 25 accesos de la empresa en orden descendente.');
comprobarPaginacion($segunda['pagina'] === 2 && count($segunda['accesos']) === 25
    && $segunda['accesos'][0]['id_acceso'] === 32 && $segunda['accesos'][24]['id_acceso'] === 8,
    'La segunda página debe continuar sin duplicados.');
comprobarPaginacion($ultima['pagina'] === 3 && count($ultima['accesos']) === 7,
    'Una página fuera de rango debe volver a la última disponible.');
comprobarPaginacion(!in_array(102, array_column($consultar([])['accesos'], 'id_acceso'), true),
    'No se deben listar accesos asociados a lugares no visibles en OpenDoors.');

$busqueda = $consultar(['f_id' => '1']);
comprobarPaginacion($busqueda['total'] === 15 && end($busqueda['accesos'])['id_acceso'] === 1,
    'La búsqueda debe incluir registros anteriores a la primera página sin incluir otros invisibles o empresas.');
$porLocal = $consultar(['f_local_id' => '2', 'f_local' => 'Otro local - Direccion']);
comprobarPaginacion($porLocal['total'] === 28 && count($porLocal['accesos']) === 25,
    'La selección de local debe aplicarse antes de paginar.');
$porDireccion = $consultar(['f_local' => '100%']);
comprobarPaginacion($porDireccion['total'] === 29, 'El porcentaje debe buscarse literalmente en la dirección.');
comprobarPaginacion($consultar(['f_empresa' => 'ajena'])['total'] === 0,
    'El filtro de empresa no debe acceder a empresas ajenas.');
comprobarPaginacion($consultar(['f_empresa' => 'EMPRESA UNO'])['total'] === 57
    && $consultar(['f_local_id' => '3'])['total'] === 0,
    'Los filtros deben conservar el alcance de empresa.');
comprobarPaginacion($consultar(['f_id' => "1%' OR 1=1 --"])['total'] === 0,
    'Los filtros deben tratar caracteres especiales como datos.');
comprobarPaginacion($consultar(['f_ejecutado' => 'No'], false)['total'] === 28,
    'El estado debe filtrarse antes de paginar también en habilitación.');
if ($mysql) {
    comprobarPaginacion($consultar(['f_local' => 'LOCAL PRINCIPAL'])['total'] === 29,
        'La búsqueda debe ignorar acentos y mayúsculas en MariaDB.');
}

$desde = $consultar(['f_desde' => '2026-01-02']);
$hasta = $consultar(['f_hasta' => '2026-01-02']);
comprobarPaginacion($desde['total'] === 28 && $hasta['total'] === 29,
    'Los filtros de fechas deben respetar el día civil de cada local.');

$insertar->execute([102, 2, 1, gmdate('Y-m-d H:i:s', time() - 3600),
    gmdate('Y-m-d H:i:s', time() + 3600), 0, 1, 0]);
$insertar->execute([103, 2, 1, null, null, 0, 1, 0]);
comprobarPaginacion($consultar(['f_id' => '102', 'f_enrango' => 'Sí'])['total'] === 1
    && $consultar(['f_id' => '103', 'f_enrango' => 'No'])['total'] === 1,
    'El filtro de disponibilidad debe coincidir con la presentación, incluso con fechas nulas.');
$insertar->execute([104, 2, 1, '9999-12-31 23:59:59', '9999-12-31 23:59:59', 0, 1, 0]);
$insertar->execute([105, 2, 1, '1000-01-01 00:00:00', '1000-01-01 00:00:00', 0, 1, 0]);
comprobarPaginacion($consultar(['f_id' => '104', 'f_desde' => '9999-12-31'])['total'] === 1
    && $consultar(['f_id' => '105', 'f_hasta' => '1000-01-01'])['total'] === 1,
    'Los extremos de DATETIME deben poder filtrarse sin desbordamientos.');

foreach ([
    ['America/New_York', '2026-03-08'],
    ['America/Havana', '2020-11-01'],
    ['Pacific/Apia', '2011-12-30'],
    ['+05:30', '2026-01-02'],
    ['EST', '2026-01-02'],
] as [$zona, $fecha]) {
    foreach ([true, false] as $esDesde) {
        $rangos = rangosFechaLocal($fecha, $zona, $esDesde);
        $centro = (new DateTimeImmutable($fecha, new DateTimeZone('UTC')))->getTimestamp();
        for ($instante = $centro - 172800; $instante <= $centro + 259200; $instante += 900) {
            $diaLocal = (new DateTimeImmutable('@' . $instante))->setTimezone(new DateTimeZone($zona))->format('Y-m-d');
            $esperado = $esDesde ? $diaLocal >= $fecha : $diaLocal <= $fecha;
            $coincide = false;
            foreach ($rangos as [$inicio, $fin]) {
                if (($inicio === null || $instante >= $inicio) && ($fin === null || $instante < $fin)) {
                    $coincide = true;
                }
            }
            comprobarPaginacion($coincide === $esperado, "Filtro horario incorrecto: $zona $fecha $instante.");
        }
    }
}
foreach ([['pagina' => '0'], ['f_desde' => '2026-02-30'], ['f_local' => ['x']]] as $invalido) {
    try {
        parametrosListadoAccesos($invalido);
        throw new RuntimeException('Debe rechazarse el filtro inválido.');
    } catch (InvalidArgumentException $e) {
        comprobarPaginacion($e->getMessage() !== '', 'El error debe explicarse.');
    }
}
echo "OK: paginación, filtros, empresas y zonas horarias.\n";
