<?php

$raw = env('APP_INTERNAL_PREFIX', '');
$candidate = is_string($raw) ? trim($raw, '/') : '';

$internalPrefix = '';
if ($candidate !== '' && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $candidate)) {
    $internalPrefix = $candidate;
}

return [

    /*
    |--------------------------------------------------------------------------
    | Segmento opaco para rutas internas (autenticadas)
    |--------------------------------------------------------------------------
    |
    | Si defines APP_INTERNAL_PREFIX (8–64 caracteres: letras, números, - _)
    | las rutas del panel (dashboard, SOC, usuarios, etc.) quedarán bajo
    | /{prefijo}/... en lugar de la raíz. Login, logout y Jetstream siguen
    | en rutas estándar (/login, /user/profile, ...).
    |
    */

    'internal_prefix' => $internalPrefix,

    /*
    |--------------------------------------------------------------------------
    | Ruta de inicio tras autenticación (Fortify)
    |--------------------------------------------------------------------------
    */

    'home_after_login' => $internalPrefix === ''
        ? '/dashboard'
        : '/'.$internalPrefix.'/dashboard',

];
