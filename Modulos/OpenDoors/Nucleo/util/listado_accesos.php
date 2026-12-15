<?php

const ACCESOS_POR_PAGINA = 25;

function parametrosListadoAccesos(array $entrada): array
{
    $parametros = [];
    foreach (['f_id', 'f_desde', 'f_hasta', 'f_local', 'f_local_id', 'f_empresa',
              'f_ejecutado', 'f_habilitado', 'f_enrango', 'pagina'] as $clave) {
        $valor = $entrada[$clave] ?? '';
        if (!is_string($valor)) {
            throw new InvalidArgumentException('Filtro no válido.');
        }
        $parametros[$clave] = trim($valor);
    }
    foreach (['f_desde', 'f_hasta'] as $clave) {
        if ($parametros[$clave] !== '') {
            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $parametros[$clave], new DateTimeZone('UTC'));
            if (!$fecha || $fecha->format('Y-m-d') !== $parametros[$clave]
                || (int) $fecha->format('Y') < 1000) {
                throw new InvalidArgumentException('Fecha de filtro no válida.');
            }
        }
    }
    foreach (['f_ejecutado', 'f_habilitado', 'f_enrango'] as $clave) {
        if (!in_array($parametros[$clave], ['', 'Sí', 'No'], true)) {
            throw new InvalidArgumentException('Filtro de estado no válido.');
        }
    }
    foreach (['f_local_id', 'pagina'] as $clave) {
        if ($parametros[$clave] !== ''
            && filter_var($parametros[$clave], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new InvalidArgumentException('Número de página o local no válido.');
        }
    }
    return $parametros;
}

function patronListadoAccesos(string $valor): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $valor) . '%';
}

function rangosFechaLocal(string $fecha, string $zona, bool $desde): array
{
    $limite = (new DateTimeImmutable($fecha, new DateTimeZone('UTC')))
        ->modify($desde ? '+0 days' : '+1 day')->getTimestamp();
    // Los cambios de zona pueden repetir u omitir horas y hasta un día civil.
    $inicio = $limite - 3 * 86400;
    $fin = $limite + 3 * 86400;
    try {
        $zonaLocal = new DateTimeZone($zona);
    } catch (Exception $e) {
        throw new LogicException('La zona horaria del local no es válida.', 0, $e);
    }
    $transiciones = $zonaLocal->getTransitions($inicio, $fin);
    if ($transiciones === false) {
        $umbral = $limite - $zonaLocal->getOffset(new DateTimeImmutable('@' . $limite));
        return $desde ? [[$umbral, null]] : [[null, $umbral]];
    }
    $rangos = $desde ? [] : [[null, $inicio]];
    foreach ($transiciones as $indice => $transicion) {
        $a = $transicion['ts'];
        $b = $transiciones[$indice + 1]['ts'] ?? $fin;
        $umbral = $limite - $transicion['offset'];
        if ($desde) {
            $a = max($a, $umbral);
        } else {
            $b = min($b, $umbral);
        }
        if ($a < $b) {
            $rangos[] = [$a, $b];
        }
    }
    if ($desde) {
        $rangos[] = [$fin, null];
    }
    $unidos = [];
    foreach ($rangos as [$a, $b]) {
        $ultimo = count($unidos) - 1;
        if ($ultimo >= 0 && $unidos[$ultimo][1] === $a) {
            $unidos[$ultimo][1] = $b;
        } else {
            $unidos[] = [$a, $b];
        }
    }
    return $unidos;
}

function condicionFechaListado(string $columna, string $fecha, bool $desde, array $zonas, array &$valores): string
{
    $alternativas = [];
    foreach ($zonas as $zona) {
        $rangos = [];
        $valores[] = $zona;
        foreach (rangosFechaLocal($fecha, $zona, $desde) as [$inicio, $fin]) {
            // Límites UTC del tipo DATETIME de MySQL; el extremo superior es exclusivo.
            $minimo = -30610224000;
            $maximoExclusivo = 253402300800;
            if (($inicio !== null && $inicio >= $maximoExclusivo) || ($fin !== null && $fin <= $minimo)) {
                continue;
            }
            $limites = [];
            if ($inicio !== null && $inicio > $minimo) {
                $limites[] = "$columna >= ?";
                $valores[] = gmdate('Y-m-d H:i:s', $inicio);
            }
            if ($fin !== null && $fin < $maximoExclusivo) {
                $limites[] = "$columna < ?";
                $valores[] = gmdate('Y-m-d H:i:s', $fin);
            }
            $rangos[] = $limites ? '(' . implode(' AND ', $limites) . ')' : '(1 = 1)';
        }
        $alternativas[] = '(l.zonaHoraria = ? AND (' . ($rangos ? implode(' OR ', $rangos) : '1 = 0') . '))';
    }
    return $alternativas ? '(' . implode(' OR ', $alternativas) . ')' : '1 = 0';
}

function consultarListadoAccesos(PDO $pdo, int $idEmpresa, string $nombreEmpresa, array $filtros, bool $conDireccion): array
{
    $ahora = ahoraVigenciaAccesos();
    $union = ' FROM v_od_accesos a INNER JOIN v_od_locales l
        ON l.idLocal = a.idLocal AND l.idEmpresa = a.idEmpresa';
    $condiciones = ['a.idEmpresa = ?', 'a.eliminado = 0', 'l.visible = 1'];
    $valores = [$idEmpresa];
    $textoUnicode = static fn(string $expresion): string => $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? $expresion : "CONVERT($expresion USING utf8mb4)";
    foreach (['f_id' => 'CAST(a.idAcceso AS CHAR)', 'f_empresa' => '?'] as $clave => $columna) {
        if ($filtros[$clave] !== '') {
            $condiciones[] = $textoUnicode($columna) . " COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'";
            if ($clave === 'f_empresa') {
                $valores[] = $nombreEmpresa;
            }
            $valores[] = patronListadoAccesos($filtros[$clave]);
        }
    }
    if ($filtros['f_local_id'] !== '' && $conDireccion) {
        $condiciones[] = 'a.idLocal = ?';
        $valores[] = (int) $filtros['f_local_id'];
    } elseif ($filtros['f_local'] !== '') {
        $columna = $conDireccion ? "CONCAT(l.nombreLocal, ' - ', COALESCE(l.direccionLocal, ''))" : 'l.nombreLocal';
        $condiciones[] = $textoUnicode($columna) . " COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'";
        $valores[] = patronListadoAccesos($filtros['f_local']);
    }
    foreach (['f_ejecutado' => 'a.ejecutado', 'f_habilitado' => 'a.habilitado'] as $clave => $columna) {
        if ($filtros[$clave] !== '') {
            $condiciones[] = "$columna = ?";
            $valores[] = $filtros[$clave] === 'Sí' ? 1 : 0;
        }
    }
    if ($filtros['f_enrango'] !== '') {
        $condiciones[] = 'COALESCE((? BETWEEN a.activoDesde AND a.activoHasta AND a.habilitado = 1 AND a.ejecutado = 0), 0) = ?';
        $valores[] = $ahora;
        $valores[] = $filtros['f_enrango'] === 'Sí' ? 1 : 0;
    }
    if ($filtros['f_desde'] !== '' || $filtros['f_hasta'] !== '') {
        $consultaZonas = $pdo->prepare('SELECT DISTINCT l.zonaHoraria' . $union . ' WHERE a.idEmpresa = ? AND a.eliminado = 0 AND l.visible = 1');
        $consultaZonas->execute([$idEmpresa]);
        $zonas = $consultaZonas->fetchAll(PDO::FETCH_COLUMN);
        foreach (['f_desde' => ['a.activoDesde', true], 'f_hasta' => ['a.activoHasta', false]] as $clave => [$columna, $desde]) {
            if ($filtros[$clave] !== '') {
                $condiciones[] = condicionFechaListado($columna, $filtros[$clave], $desde, $zonas, $valores);
            }
        }
    }
    $where = ' WHERE ' . implode(' AND ', $condiciones);
    $conteo = $pdo->prepare('SELECT COUNT(*)' . $union . $where);
    foreach ($valores as $indice => $valor) {
        $conteo->bindValue($indice + 1, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $conteo->execute();
    $total = (int) $conteo->fetchColumn();
    $paginas = max(1, (int) ceil($total / ACCESOS_POR_PAGINA));
    $pagina = min($paginas, $filtros['pagina'] === '' ? 1 : (int) $filtros['pagina']);
    $consulta = $pdo->prepare(
        'SELECT a.idAcceso AS id_acceso, a.idLocal AS id_local, a.activoDesde AS activo_desde,
                a.activoHasta AS activo_hasta, l.nombreLocal AS nombre_local,
                l.direccionLocal AS direccion_local, ? AS nombre_empresa, a.ejecutado, a.habilitado,
                l.zonaHoraria, (? BETWEEN a.activoDesde AND a.activoHasta AND a.habilitado = 1 AND a.ejecutado = 0) AS en_rango'
        . $union . $where . ' ORDER BY a.idAcceso DESC LIMIT ? OFFSET ?'
    );
    $parametros = array_merge([$nombreEmpresa, $ahora], $valores, [ACCESOS_POR_PAGINA, ($pagina - 1) * ACCESOS_POR_PAGINA]);
    foreach ($parametros as $indice => $valor) {
        $consulta->bindValue($indice + 1, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $consulta->execute();
    return ['accesos' => $consulta->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
}

function urlListadoAccesos(string $ruta, array $parametros): string
{
    return $ruta . ($parametros ? (str_contains($ruta, '?') ? '&' : '?') . http_build_query($parametros) : '');
}

function filtrosRetornoAccesos(array $get, array $post): array
{
    $filtros = [];
    foreach (['f_id', 'f_desde', 'f_hasta', 'f_local', 'f_local_id', 'f_empresa',
              'f_ejecutado', 'f_habilitado', 'f_enrango', 'pagina'] as $clave) {
        $valor = $post[$clave] ?? $get[$clave] ?? null;
        if ($valor !== null) {
            if (!is_string($valor)) {
                throw new InvalidArgumentException('Filtro no válido.');
            }
            $filtros[$clave] = $valor;
        }
    }
    return $filtros;
}
