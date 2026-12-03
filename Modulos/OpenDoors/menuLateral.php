<?php
return static function (array $modulo, string $nombreWeb): array {
    require_once __DIR__ . '/Nucleo/util/db.php';
    $idEmpresa = (int) ($modulo['idEmpresa'] ?? $_SESSION['empresa_id']);
    $stmt = getOpenDoorsPDO()->prepare(
        'SELECT idLocal, nombreLocal FROM v_od_locales
         WHERE idEmpresa = ? AND eliminado = 0 ORDER BY nombreLocal, idLocal'
    );
    $stmt->execute([$idEmpresa]);
    $iconoLocal = 'M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7zm0 4a3 3 0 1 1 0 6 3 3 0 0 1 0-6z';
    $lugares = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $local) {
        $lugares[] = [$local['nombreLocal'], null, 'OpenDoors/Locales/localSeleccionado?id=' . $local['idLocal'], 'local-' . $local['idLocal'], $iconoLocal];
    }

    $icono = 'M5 3h14v18H5zm9 8a1 1 0 1 0 0 2 1 1 0 0 0 0-2z';
    $iconoLugares = 'M3 10h18v11H3zm2-6h14v4H5zm4 9h6v8H9z';
    return [
        'prioridad' => 0,
        'principal' => [$nombreWeb, $icono, [
            ['Dashboard', null, 'OpenDoors/Dashboard/resumen', 'dashboard', 'M3 3h8v10H3zm10 0h8v6h-8zM3 15h8v6H3zm10-4h8v10h-8z'],
            ['Lugares', $lugares, null, 'locales', $iconoLugares, 'Sin lugares',
                'opendoors-lugares-' . $idEmpresa, $iconoLocal],
            ['Accesos', [
                ['Crear', null, 'OpenDoors/Accesos/SeleccionarLocalAcceso', 'crear',
                    'M11 4h2v7h7v2h-7v7h-2v-7H4v-2h7z'],
                ['Listar (y editar)', null, 'OpenDoors/Accesos/listarAccesos', 'listar',
                    'M3 5h2v2H3zm4 0h14v2H7zM3 11h2v2H3zm4 0h14v2H7zM3 17h2v2H3zm4 0h9v2H7z'],
                ['Habilitar/Deshabilitar', null, 'OpenDoors/Accesos/busquedaAccesoRevocar', 'revocar',
                    'M7 6h10a6 6 0 1 1 0 12H7A6 6 0 0 1 7 6zm0 2a4 4 0 1 0 0 8 4 4 0 0 0 0-8z'],
                ['Eliminar', null, 'OpenDoors/Accesos/busquedaAccesoRevocar?modo=eliminar', 'eliminar',
                    'M9 3h6l1 2h4v2H4V5h4zm-3 5h12l-1 12a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2zm4 2v9h2v-9zm4 0v9h2v-9z'],
            ], null, 'accesos', 'M12.65 10A6 6 0 1 0 12.65 14H17v4h4v-4h2v-4zM7 14a2 2 0 1 1 0-4 2 2 0 0 1 0 4z'],
            ['Dispositivos', [
                ['Ver estado', null, 'OpenDoors/Microcontroladores/verEstado'], ['Ver actividad', null, 'OpenDoors/Microcontroladores/verActividad'],
            ], null, 'dispositivos-de-apertura', 'M6 6h12v12H6zM9 9v6h6V9zM7 3h2v3H7zm4 0h2v3h-2zm4 0h2v3h-2zM7 18h2v3H7zm4 0h2v3h-2zm4 0h2v3h-2z'],
        ]],
        'configuracion' => [$modulo['nombreModulo'], [
            ['Lugares', null, 'Configuracion/OpenDoors/locales.php', 'locales', $iconoLugares],
            ['Restaurar información', null, 'Configuracion/OpenDoors/RestaurarInformacion.php', 'restaurar-informacion',
                'M12 5a7 7 0 1 1-6.7 9H3.2A9 9 0 1 0 5 6.4V3H3v7h7V8H6.3A7 7 0 0 1 12 5z'],
        ], null, 'opendoors', $icono],
        'script' => '../Modulos/OpenDoors/menuLateral.js',
        'guia' => __DIR__ . '/guia.php',
    ];
};
