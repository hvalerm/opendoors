<?php

$nombreWeb = 'OpenDoors';

// URL publica de esta instalacion. En XAMPP: http://localhost/OpenDoors_V2
// Los enlaces compartidos, las llamadas de acceso y el inicio de sesion usan esta URL.
$urlBase = getenv('URL_BASE');
if ($urlBase === false || trim($urlBase) === '') {
    throw new RuntimeException('Falta la variable de entorno URL_BASE.');
}
if (str_starts_with($urlBase, '//')) {
    $urlBase = 'https:' . $urlBase;
} elseif (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $urlBase)) {
    $urlBase = 'https://' . $urlBase;
}
$partesUrlBase = parse_url($urlBase);
if (!filter_var($urlBase, FILTER_VALIDATE_URL) || $partesUrlBase === false
    || !in_array(strtolower($partesUrlBase['scheme'] ?? ''), ['http', 'https'], true)
    || isset($partesUrlBase['user']) || isset($partesUrlBase['pass'])
    || isset($partesUrlBase['query']) || isset($partesUrlBase['fragment'])) {
    throw new RuntimeException('URL_BASE debe ser una URL absoluta HTTP o HTTPS, sin credenciales, consulta ni fragmento.');
}

// Rutas relativas a la URL base, sin barra inicial.
// Deben coincidir con las rutas publicadas por el servidor; cambiarlas no mueve los archivos.
$rutaApi = 'ApiSystem';
// Las URL nuevas no llevan extensión; las antiguas con .php siguen funcionando.
$rutaApiBoard = $rutaApi . '/api_board';
$rutaApiMicrocontrolador = $rutaApi . '/api_microcontrolador';
$rutaApiRestore = $rutaApi . '/api_restore';
$rutaApiOrdenApertura = $rutaApi . '/ordenDeApertura_porLinkAcceso';
$rutaAccesoPuerta = 'accesoPuerta';

$urlBase = rtrim($urlBase, '/');
$urlApi = $urlBase . '/' . $rutaApi;
$urlApiBoard = $urlBase . '/' . $rutaApiBoard;
$urlApiMicrocontrolador = $urlBase . '/' . $rutaApiMicrocontrolador;
$urlApiRestore = $urlBase . '/' . $rutaApiRestore;
$urlApiOrdenApertura = $urlBase . '/' . $rutaApiOrdenApertura;
$urlAccesoPuerta = $urlBase . '/' . $rutaAccesoPuerta;
$urlLogin = $urlBase . '/login';